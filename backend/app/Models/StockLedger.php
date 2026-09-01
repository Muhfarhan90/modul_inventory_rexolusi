<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockLedger extends Model
{
    protected $fillable = [
        'product_id',
        'warehouse_id',
        'type',
        'quantity',
        'reference_id',
        'note',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope('warehouse', function (Builder $query): void {
            if (request()->filled('warehouse_id')) {
                $query->where('stock_ledgers.warehouse_id', request()->integer('warehouse_id'));
            }
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
