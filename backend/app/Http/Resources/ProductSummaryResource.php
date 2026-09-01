<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $currentStock = (int) $this->current_stock;
        $minStock = (int) $this->min_stock;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'sku' => $this->sku,
            'unit' => $this->unit,
            'current_stock' => $currentStock,
            'min_stock' => $minStock,
            'low_stock' => $currentStock < $minStock,
        ];
    }
}
