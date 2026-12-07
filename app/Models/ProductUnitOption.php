<?php

namespace App\Models;

use Database\Factories\ProductUnitOptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductUnitOption extends Model
{
    /** @use HasFactory<ProductUnitOptionFactory> */
    use HasFactory;

    protected $fillable = ['product_id', 'product_variant_id', 'variant_scope', 'unit_id', 'price', 'stock', 'minimum_stock'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'stock' => 'decimal:3', 'minimum_stock' => 'decimal:3'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
