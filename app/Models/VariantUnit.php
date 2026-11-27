<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VariantUnit extends Model
{
    protected $fillable = ['variant_id', 'unit_id', 'factor_to_base', 'price'];

    protected function casts(): array
    {
        return ['factor_to_base' => 'decimal:3', 'price' => 'decimal:2'];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
