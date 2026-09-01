<?php

namespace App\Services;

use App\Models\StockLedger;
use App\Models\Product;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function stockSummary(bool $lowStock): Collection
    {
        $stockTotal = "COALESCE(SUM(CASE WHEN stock_ledgers.type = 'in' THEN stock_ledgers.quantity WHEN stock_ledgers.type = 'out' THEN -stock_ledgers.quantity WHEN stock_ledgers.type = 'transfer' THEN stock_ledgers.quantity ELSE 0 END), 0)";

        return Product::query()
            ->leftJoin('stock_ledgers', 'products.id', '=', 'stock_ledgers.product_id')
            ->select('products.id', 'products.name', 'products.sku', 'products.unit', 'products.min_stock')
            ->selectRaw("{$stockTotal} as current_stock")
            ->groupBy('products.id', 'products.name', 'products.sku', 'products.unit', 'products.min_stock')
            ->when($lowStock, fn ($query) => $query->havingRaw("{$stockTotal} < products.min_stock"))
            ->orderBy('products.name')
            ->get();
    }

    public function stockIn(array $data): StockLedger
    {
        return StockLedger::create([...$data, 'type' => 'in'])->load(['product', 'warehouse']);
    }

    public function stockOut(array $data): StockLedger
    {
        $movement = DB::transaction(function () use ($data): StockLedger {
            Warehouse::query()->whereKey($data['warehouse_id'])->lockForUpdate()->firstOrFail();

            if ($data['quantity'] > $this->currentStock($data['product_id'], $data['warehouse_id'])) {
                throw ValidationException::withMessages([
                    'quantity' => ['Jumlah stok keluar melebihi stok tersedia.'],
                ]);
            }

            return StockLedger::create([...$data, 'type' => 'out']);
        });

        return $movement->load(['product', 'warehouse']);
    }

    public function transfer(array $data): array
    {
        $movements = DB::transaction(function () use ($data): array {
            Warehouse::query()
                ->whereIn('id', [$data['source_warehouse_id'], $data['destination_warehouse_id']])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($data['quantity'] > $this->currentStock($data['product_id'], $data['source_warehouse_id'])) {
                throw ValidationException::withMessages([
                    'quantity' => ['Jumlah transfer melebihi stok tersedia.'],
                ]);
            }

            $referenceId = $data['reference_id'] ?? random_int(1, PHP_INT_MAX);
            $note = $data['note'] ?? 'Transfer antar gudang';

            return [
                StockLedger::create([
                    'product_id' => $data['product_id'],
                    'warehouse_id' => $data['source_warehouse_id'],
                    'type' => 'transfer',
                    'quantity' => -$data['quantity'],
                    'reference_id' => $referenceId,
                    'note' => $note,
                ]),
                StockLedger::create([
                    'product_id' => $data['product_id'],
                    'warehouse_id' => $data['destination_warehouse_id'],
                    'type' => 'transfer',
                    'quantity' => $data['quantity'],
                    'reference_id' => $referenceId,
                    'note' => $note,
                ]),
            ];
        });

        $movements[0]->load(['product', 'warehouse']);
        $movements[1]->load(['product', 'warehouse']);

        return $movements;
    }

    public function report(array $data): array
    {
        return [
            'current_stock' => $this->currentStock($data['product_id'], $data['warehouse_id']),
            'movements' => StockLedger::query()
                ->with(['product', 'warehouse'])
                ->where('product_id', $data['product_id'])
                ->where('warehouse_id', $data['warehouse_id'])
                ->latest()
                ->paginate(10),
        ];
    }

    public function currentStock(int $productId, int $warehouseId): int
    {
        return (int) StockLedger::query()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'in' THEN quantity WHEN type = 'out' THEN -quantity WHEN type = 'transfer' THEN quantity ELSE 0 END), 0) as current_stock")
            ->value('current_stock');
    }
}
