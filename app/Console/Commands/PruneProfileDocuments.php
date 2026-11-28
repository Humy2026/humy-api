<?php

namespace App\Console\Commands;

use App\Models\ProfileDocument;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneProfileDocuments extends Command
{
    protected $signature = 'documents:prune';

    protected $description = 'Elimina archivos privados sin registro y con más de 24 horas de antigüedad';

    public function handle(): int
    {
        $disk = Storage::disk('documents');
        $cutoff = now()->subDay()->timestamp;
        $deleted = 0;
        foreach ($disk->allFiles('profiles') as $path) {
            if ($disk->lastModified($path) < $cutoff && ! ProfileDocument::query()->where('path', $path)->exists()) {
                if (! $disk->delete($path)) {
                    $this->error('No se pudo completar la limpieza de documentos.');

                    return self::FAILURE;
                }
                $deleted++;
            }
        }
        $this->info("Archivos eliminados: {$deleted}");

        return self::SUCCESS;
    }
}
