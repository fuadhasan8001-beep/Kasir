<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductVariant extends Model
{
    protected $fillable = ['product_id', 'name', 'diameter', 'length', 'height', 'width', 'shape', 'type', 'specifications', 'selling_price', 'is_active'];

    protected function casts(): array
    {
        return [
            'specifications' => 'array',
            'selling_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function unitOptions(): HasMany
    {
        return $this->hasMany(ProductUnitOption::class);
    }
}
