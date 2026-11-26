<?php

namespace App\Jobs;

use App\Exceptions\PublishException;
use App\Models\Deployment;
use App\Services\BulkArticles;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Un lote de una acción masiva. Al terminar encola el siguiente, así que cada trabajo dura poco
 * aunque la selección sea de miles de artículos y un corte solo pierde un lote.
 */
class RunBulkArticles implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 40;

    public int $timeout = 600;

    public function __construct(public readonly int $deploymentId)
    {
    }

    public function handle(BulkArticles $bulk): void
    {
        $deployment = Deployment::find($this->deploymentId);

        if (! $deployment) {
            return;
        }

        try {
            $more = $bulk->runBatch($deployment);
        } catch (PublishException $e) {
            // Otra publicación tiene el blog bloqueado: se vuelve a intentar en unos segundos.
            if ($e->errorCode === PublishException::LOCK_TIMEOUT && $this->attempts() < $this->tries) {
                $this->release(30);

                return;
            }

            $bulk->fail($deployment, $e);

            return;
        }

        if ($more) {
            static::dispatch($this->deploymentId);
        }
    }

    /** Un fallo fuera del flujo controlado (memoria, tiempo) no debe dejar la operación «en curso». */
    public function failed(Throwable $e): void
    {
        $deployment = Deployment::find($this->deploymentId);

        if ($deployment && in_array($deployment->status, [Deployment::STATUS_QUEUED, Deployment::STATUS_RUNNING], true)) {
            app(BulkArticles::class)->fail($deployment, PublishException::make(PublishException::INCOMPLETE, null, $e));
        }
    }
}
