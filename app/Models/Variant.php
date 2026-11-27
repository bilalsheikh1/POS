<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Variant extends Model
{
    protected $fillable = ['product_id', 'base_unit_id', 'name', 'sku', 'default_price', 'cost_price'];

    protected function casts(): array
    {
        return ['default_price' => 'decimal:2', 'cost_price' => 'decimal:2'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    public function unitOptions(): HasMany
    {
        return $this->hasMany(VariantUnit::class);
    }

    public function stockRecords(): HasMany
    {
        return $this->hasMany(BranchStock::class);
    }

    public function stockReceiptItems(): HasMany
    {
        return $this->hasMany(StockReceiptItem::class);
    }

    public function customerPrices(): HasMany
    {
        return $this->hasMany(CustomerPrice::class);
    }
}
