<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['label', 'address_line_1', 'address_line_2', 'neighborhood', 'reference', 'type', 'is_default'])]
class Address extends Model
{
    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }
}
