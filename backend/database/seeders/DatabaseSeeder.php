<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\StockLedger;
use App\Models\Warehouse;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $productData = [
            'keyboard' => ['name' => 'Keyboard Mechanical', 'sku' => 'KB-001', 'unit' => 'pcs', 'min_stock' => 100],
            'mouse' => ['name' => 'Mouse Wireless', 'sku' => 'MS-001', 'unit' => 'pcs', 'min_stock' => 50],
            'monitor' => ['name' => 'Monitor LED 24 Inch', 'sku' => 'MN-001', 'unit' => 'pcs', 'min_stock' => 80],
        ];

        $products = [];

        foreach ($productData as $key => $product) {
            $products[$key] = Product::create($product);
        }
        $warehouseData = [
            'surabaya' => ['name' => 'Gudang Surabaya', 'location' => 'Surabaya'],
            'sidoarjo' => ['name' => 'Gudang Sidoarjo', 'location' => 'Sidoarjo'],
        ];

        $warehouses = [];

        foreach ($warehouseData as $key => $warehouse) {
            $warehouses[$key] = Warehouse::create($warehouse);
        }

        $movements = [
            ['product_id' => $products['keyboard']->id, 'warehouse_id' => $warehouses['surabaya']->id, 'type' => 'in', 'quantity' => 100, 'reference_id' => 1001, 'note' => 'Stok awal keyboard'],
            ['product_id' => $products['mouse']->id, 'warehouse_id' => $warehouses['surabaya']->id, 'type' => 'in', 'quantity' => 80, 'reference_id' => 1002, 'note' => 'Stok awal mouse'],
            ['product_id' => $products['monitor']->id, 'warehouse_id' => $warehouses['sidoarjo']->id, 'type' => 'in', 'quantity' => 50, 'reference_id' => 1003, 'note' => 'Stok awal monitor'],
            ['product_id' => $products['keyboard']->id, 'warehouse_id' => $warehouses['surabaya']->id, 'type' => 'out', 'quantity' => 10, 'reference_id' => 1004, 'note' => 'Penjualan keyboard'],
            ['product_id' => $products['mouse']->id, 'warehouse_id' => $warehouses['surabaya']->id, 'type' => 'out', 'quantity' => 15, 'reference_id' => 1005, 'note' => 'Penjualan mouse'],
            ['product_id' => $products['monitor']->id, 'warehouse_id' => $warehouses['sidoarjo']->id, 'type' => 'out', 'quantity' => 5, 'reference_id' => 1006, 'note' => 'Penjualan monitor'],
            ['product_id' => $products['keyboard']->id, 'warehouse_id' => $warehouses['surabaya']->id, 'type' => 'transfer', 'quantity' => -20, 'reference_id' => 2001, 'note' => 'Transfer ke Gudang Sidoarjo'],
            ['product_id' => $products['keyboard']->id, 'warehouse_id' => $warehouses['sidoarjo']->id, 'type' => 'transfer', 'quantity' => 20, 'reference_id' => 2001, 'note' => 'Transfer dari Gudang Surabaya'],
            ['product_id' => $products['monitor']->id, 'warehouse_id' => $warehouses['surabaya']->id, 'type' => 'in', 'quantity' => 40, 'reference_id' => 1007, 'note' => 'Penerimaan monitor'],
            ['product_id' => $products['monitor']->id, 'warehouse_id' => $warehouses['surabaya']->id, 'type' => 'out', 'quantity' => 10, 'reference_id' => 1008, 'note' => 'Penjualan monitor'],
        ];

        foreach ($movements as $movement) {
            StockLedger::create($movement);
        }
    }
}
