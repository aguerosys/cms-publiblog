<?php

namespace App\Console\Commands;

use App\Models\Article;
use App\Models\Blog;
use App\Models\Deployment;
use App\Services\ArticleStorage;
use App\Services\BlogRegenerator;
use App\Services\SlugService;
use Illuminate\Console\Command;

/**
 * Devuelve su dirección de WordPress a las entradas que se importaron cuando el CMS recortaba las direcciones
 * a 80 caracteres, y vuelve a subirlas: la dirección recortada redirige (301) a la original.
 *
 *   blog:restore-wp-slugs 3 --dry-run   solo muestra cuáles cambiaría
 *   blog:restore-wp-slugs 3             las cambia y las vuelve a subir
 *
 * Solo toca las que están exactamente recortadas: una dirección que se cambió por otro motivo no se modifica.
 */
class RestoreWordPressSlugs extends Command
{
    /** Largo al que se recortaban. */
    private const OLD_LIMIT = 80;

    protected $signature = 'blog:restore-wp-slugs {blog : ID del blog} {--dry-run : Solo mostrar lo que cambiaría}';

    protected $description = 'Recupera las direcciones largas de WordPress que se importaron recortadas';

    public function handle(ArticleStorage $storage, SlugService $slugs, BlogRegenerator $regenerator): int
    {
        $blog = Blog::find($this->argument('blog'));

        if (! $blog) {
            $this->error('No existe ese blog.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        if (! $dryRun && $regenerator->isRunning($blog)) {
            $this->error('Hay una regeneración, importación o acción masiva en curso en este blog. Espera a que termine.');

            return self::FAILURE;
        }

        if (! $dryRun && ! $blog->canPublish()) {
            $this->error('Antes hay que dejar la conexión del blog en estado correcto.');

            return self::FAILURE;
        }

        $changed = 0;
        $skipped = 0;

        $imported = Article::where('blog_id', $blog->id)->where('source_ref', 'like', 'wp:%')->orderBy('id')->get();

        foreach ($imported as $article) {
            $json = $storage->readJson($blog->id, $article->public_id);
            // El último tramo de la URL antigua es el slug de WordPress. Los borradores (?p=123) no tienen.
            $path = trim((string) parse_url((string) ($json['import']['url'] ?? ''), PHP_URL_PATH), '/');
            $original = $path === '' ? '' : $slugs->normalize(rawurldecode(basename($path)));
            $current = (string) $article->slug;

            if (strlen($original) <= self::OLD_LIMIT || $current !== rtrim(substr($original, 0, self::OLD_LIMIT), '-')) {
                continue;
            }

            if ($slugs->isReserved($original) || $slugs->isTaken($blog, $original, $article) || $slugs->isCategorySlug($blog, $original)) {
                $this->warn("{$article->public_id}: «{$original}» ya está en uso; se deja como está.");
                $skipped++;

                continue;
            }

            $this->line("{$article->public_id}: {$current}");
            $this->line("     →  {$original}");
            $changed++;

            if ($dryRun) {
                continue;
            }

            // Lo publicado se lee antes de tocar el borrador (si no tiene copia propia, es el mismo archivo).
            $live = $article->remote_path ? $storage->readLiveJson($blog->id, $article->public_id) : null;

            // En el panel la dirección de un artículo publicado está bloqueada: aquí se le devuelve la suya.
            $article->timestamps = false;
            $article->slug = $original;
            $article->save();

            $storage->writeJson($blog->id, $article->public_id, ['slug' => $original] + $json);

            if ($live) {
                $storage->writePublishedJson($blog->id, $article->public_id, ['slug' => $original] + $live);
            }
        }

        if ($changed === 0) {
            $this->info($skipped ? 'No se cambió ninguna dirección.' : 'No hay direcciones recortadas.');

            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->info("Simulación: se cambiarían {$changed} direcciones.");

            return self::SUCCESS;
        }

        // Si la subida falla, el panel sigue avisando de que hay que regenerar.
        $blog->forceFill(['pages_stale_at' => now()])->save();
        $this->info("{$changed} direcciones cambiadas. Subiendo los cambios al servidor…");

        $deployment = $regenerator->runAll($regenerator->start($blog->fresh()));

        if ($deployment->status === Deployment::STATUS_OK) {
            $this->info("Publicado: {$deployment->files_count} archivos actualizados.");

            return self::SUCCESS;
        }

        $this->error(($deployment->error_message ?: 'La subida falló.').' Las direcciones ya están cambiadas: pulsa «Regenerar blog» para subirlas.');

        return self::FAILURE;
    }
}
