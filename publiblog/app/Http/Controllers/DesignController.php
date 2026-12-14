<?php

namespace App\Http\Controllers;

use App\Builder\DesignConflict;
use App\Builder\DesignRepository;
use App\Builder\PageImporter;
use App\Builder\Preview;
use App\Builder\Sanitizer;
use App\Builder\Schema;
use App\Jobs\RegenerateBlog;
use App\Models\Article;
use App\Models\Blog;
use App\Models\DesignVersion;
use App\Services\ActivityLogger;
use App\Services\BlogRegenerator;
use App\Services\MediaService;
use App\Services\TemplateValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Editor del constructor visual (solo superadmin). */
class DesignController extends Controller
{
    public function __construct(private DesignRepository $designs, private Sanitizer $sanitizer)
    {
    }

    public function edit(Blog $blog): View
    {
        $design = $this->designs->find($blog);
        $draft = $this->designs->draft($blog);

        return view('admin.design.edit', [
            'blog' => $blog,
            'boot' => [
                'baseUrl' => rtrim((string) $blog->base_url, '/').'/',
                'design' => $draft,
                'lockVersion' => $design?->lock_version ?? 0,
                'active' => $blog->template === Schema::TEMPLATE,
                'dirtyPublished' => $design?->published !== null && $design->published !== $design->draft,
                'schema' => Schema::forEditor(),
                'articles' => Article::where('blog_id', $blog->id)->whereNotNull('slug')->where('title', '!=', '')
                    ->latest('updated_at')->limit(50)->get(['public_id', 'title'])
                    ->map(fn (Article $a) => ['id' => $a->public_id, 'title' => $a->title])->all(),
                'categories' => $blog->categories()->orderBy('name')->get(['slug', 'name'])
                    ->map(fn ($c) => ['slug' => $c->slug, 'name' => $c->name])->all(),
                'versions' => $this->versions($blog),
                'urls' => [
                    'preview' => route('design.preview', $blog),
                    'save' => route('design.update', $blog),
                    'publish' => route('design.publish', $blog),
                    'restore' => route('design.restore', $blog),
                    'import' => route('design.import', $blog),
                    'media' => route('design.media.store', $blog),
                    'blog' => route('blogs.show', $blog),
                ],
            ],
        ]);
    }

    public function preview(Request $request, Blog $blog, Preview $preview): JsonResponse
    {
        $data = $request->validate([
            'payload' => ['required', 'string'],
            'active' => ['required', 'in:'.implode(',', array_keys(Schema::TEMPLATES))],
            'page' => ['required', 'in:post,archive'],
            'article' => ['nullable', 'regex:/^\d{6}$/'],
            'category' => ['nullable', 'string', 'max:80'],
        ]);

        $design = $this->sanitizer->normalize($this->decode($data['payload']));

        return response()->json([
            'html' => $preview->html($blog, $design, $data['page'], $data['active'], $data['article'] ?? null, $data['category'] ?? null),
        ]);
    }

    public function update(Request $request, Blog $blog): JsonResponse
    {
        $data = $request->validate(['payload' => ['required', 'string'], 'lock_version' => ['required', 'integer', 'min:0']]);

        try {
            $design = $this->designs->saveDraft($blog, $this->decode($data['payload']), (int) $data['lock_version']);
        } catch (DesignConflict $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json([
            'lockVersion' => $design->lock_version,
            'design' => $design->draft,
            'problems' => $this->sanitizer->problems($design->draft),
        ]);
    }

    /** Publica el borrador guardado: pasa las comprobaciones, activa el constructor y regenera el blog. */
    public function publish(Request $request, Blog $blog, TemplateValidator $validator, BlogRegenerator $regenerator): JsonResponse
    {
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:0']]);

        if (($this->designs->find($blog)?->lock_version ?? 0) !== (int) $data['lock_version']) {
            return response()->json(['message' => 'El diseño cambió desde que abriste el editor. Recarga la página.'], 409);
        }

        if ($regenerator->isRunning($blog)) {
            return response()->json(['message' => 'Hay una regeneración en curso, una importación o una acción masiva. Espera a que termine.'], 409);
        }

        $draft = $this->designs->draft($blog);
        $problems = $this->sanitizer->problems($draft) ?: $validator->validateDesign($draft);

        if ($problems) {
            return response()->json(['message' => 'No se puede publicar todavía.', 'problems' => array_values(array_unique($problems))], 422);
        }

        $this->designs->publish($blog, $request->user()->id);
        ActivityLogger::record('design.published', $blog);

        $message = $this->regenerate($blog, $request, $regenerator)
            ? 'Diseño publicado. La regeneración está en cola: verás el progreso en la página del blog.'
            : 'Diseño publicado. Cuando la conexión del blog esté en estado correcto, pulsa «Regenerar blog».';

        $request->session()->flash('status', $message);

        return response()->json(['redirect' => route('blogs.show', $blog)]);
    }

    public function restore(Request $request, Blog $blog): JsonResponse
    {
        $data = $request->validate(['number' => ['required', 'integer', 'min:1']]);

        try {
            $design = $this->designs->restore($blog, (int) $data['number']);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json(['lockVersion' => $design->lock_version, 'design' => $design->draft]);
    }

    public function deactivate(Request $request, Blog $blog, BlogRegenerator $regenerator): RedirectResponse
    {
        if ($blog->template !== Schema::TEMPLATE) {
            return redirect()->route('blogs.show', $blog);
        }

        if ($regenerator->isRunning($blog)) {
            return redirect()->route('blogs.show', $blog)->with('error', 'Hay una operación en curso. Espera a que termine.');
        }

        try {
            $template = $this->designs->deactivate($blog);
        } catch (RuntimeException $e) {
            return redirect()->route('blogs.show', $blog)->with('error', $e->getMessage());
        }

        ActivityLogger::record('design.deactivated', $blog, details: ['template' => $template]);
        $this->regenerate($blog, $request, $regenerator);

        return redirect()->route('blogs.show', $blog)->with('status', "El blog vuelve a usar la plantilla «{$template}». El diseño del constructor se conserva.");
    }

    public function import(Request $request, Blog $blog, PageImporter $importer): JsonResponse
    {
        $data = $request->validate(['payload' => ['required', 'string', 'max:3000000']]);
        $html = base64_decode($data['payload'], true);

        if ($html === false) {
            return response()->json(['message' => 'No se pudo leer el HTML.'], 422);
        }

        try {
            return response()->json($importer->import($blog, $html));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** Imágenes del diseño (logo, fondos…): se recodifican como las de los artículos y se suben a /blog/_assets/media/. */
    public function upload(Request $request, Blog $blog, MediaService $media): JsonResponse
    {
        $request->validate(['image' => ['required', 'file']]);

        try {
            [$binary, $ext] = $media->reencode($request->file('image'));
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $name = substr(hash('sha256', $binary), 0, 8).'-'.MediaService::fileName($request->file('image')->getClientOriginalName(), $ext);
        Storage::disk('blogs')->put($this->designs->mediaPath($blog, $name), $binary);

        return response()->json(['url' => '/'.config('publiblog.public_prefix').'/_assets/media/'.$name]);
    }

    public function media(Blog $blog, string $name): BinaryFileResponse
    {
        abort_unless(preg_match(DesignRepository::MEDIA_PATTERN, $name) === 1, 404);

        $path = $this->designs->mediaPath($blog, $name);
        abort_unless(Storage::disk('blogs')->exists($path), 404);

        return response()->file(Storage::disk('blogs')->path($path));
    }

    /** El diseño viaja en base64: así un cortafuegos del hosting no rechaza el guardado por llevar HTML o scripts. */
    private function decode(string $payload): array
    {
        $json = base64_decode($payload, true);
        $data = $json === false ? null : json_decode($json, true, 64);
        abort_unless(is_array($data), 422, 'El diseño no se pudo leer.');

        return $data;
    }

    private function regenerate(Blog $blog, Request $request, BlogRegenerator $regenerator): bool
    {
        if (! $blog->canPublish()) {
            return false;
        }

        RegenerateBlog::dispatch($regenerator->start($blog, $request->user())->id);

        return true;
    }

    /** @return list<array{number:int,date:string,user:string}> */
    private function versions(Blog $blog): array
    {
        $design = $this->designs->find($blog);

        if (! $design) {
            return [];
        }

        return DesignVersion::with('user')->where('design_id', $design->id)->orderByDesc('number')->limit(30)->get()
            ->map(fn (DesignVersion $v) => [
                'number' => $v->number,
                'date' => $v->created_at->setTimezone($blog->timezone ?: 'UTC')->format('d/m/Y H:i'),
                'user' => $v->user?->name ?? '',
            ])->all();
    }
}
