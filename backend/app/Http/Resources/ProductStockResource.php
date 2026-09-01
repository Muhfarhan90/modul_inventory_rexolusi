<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductStockResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $stocks = $this->stockLedgers
            ->map(function ($stock): array {
                $warehouse = $stock->warehouse;

                return [
                    'warehouse_id' => $warehouse->id,
                    'warehouse_name' => $warehouse->name,
                    'location' => $warehouse->location,
                    'current_stock' => (int) $stock->current_stock,
                ];
            })
            ->values();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'sku' => $this->sku,
            'unit' => $this->unit,
            'stocks' => $stocks,
        ];
    }
}
