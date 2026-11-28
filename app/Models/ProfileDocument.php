<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProfileDocument extends Model
{
    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    protected static function booted(): void
    {
        static::deleted(function (ProfileDocument $document): void {
            $path = $document->path;
            DB::afterCommit(function () use ($path): void {
                try {
                    Storage::disk('documents')->delete($path);
                } catch (Throwable $exception) {
                    report($exception);
                }
            });
        });
    }

    /** @return BelongsTo<Profile, $this> */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }
}
