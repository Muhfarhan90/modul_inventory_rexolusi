<?php

use App\Models\Product;
use App\Models\StockLedger;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('transfers stock between warehouses', function () {
    $product = Product::create(['name' => 'Keyboard', 'sku' => 'KB-TEST', 'unit' => 'pcs']);
    $source = Warehouse::create(['name' => 'Gudang Asal', 'location' => 'Surabaya']);
    $destination = Warehouse::create(['name' => 'Gudang Tujuan', 'location' => 'Sidoarjo']);

    StockLedger::create([
        'product_id' => $product->id,
        'warehouse_id' => $source->id,
        'type' => 'in',
        'quantity' => 20,
    ]);

    $this->postJson('/api/stock/transfer', [
        'product_id' => $product->id,
        'source_warehouse_id' => $source->id,
        'destination_warehouse_id' => $destination->id,
        'quantity' => 10,
    ])->assertCreated()->assertJsonPath('success', true);

    $this->assertDatabaseHas('stock_ledgers', [
        'product_id' => $product->id,
        'warehouse_id' => $source->id,
        'type' => 'transfer',
        'quantity' => -10,
    ]);
    $this->assertDatabaseHas('stock_ledgers', [
        'product_id' => $product->id,
        'warehouse_id' => $destination->id,
        'type' => 'transfer',
        'quantity' => 10,
    ]);
});

it('rejects a transfer when source stock is insufficient', function () {
    $product = Product::create(['name' => 'Mouse', 'sku' => 'MS-TEST', 'unit' => 'pcs']);
    $source = Warehouse::create(['name' => 'Gudang Asal', 'location' => 'Surabaya']);
    $destination = Warehouse::create(['name' => 'Gudang Tujuan', 'location' => 'Sidoarjo']);

    StockLedger::create([
        'product_id' => $product->id,
        'warehouse_id' => $source->id,
        'type' => 'in',
        'quantity' => 5,
    ]);

    $this->postJson('/api/stock/transfer', [
        'product_id' => $product->id,
        'source_warehouse_id' => $source->id,
        'destination_warehouse_id' => $destination->id,
        'quantity' => 10,
    ])->assertUnprocessable()->assertJsonPath('errors.quantity.0', 'Jumlah transfer melebihi stok tersedia.');

    $this->assertDatabaseCount('stock_ledgers', 1);
});

it('rejects a transfer when destination warehouse does not exist', function () {
    $product = Product::create(['name' => 'Monitor', 'sku' => 'MN-TEST', 'unit' => 'pcs']);
    $source = Warehouse::create(['name' => 'Gudang Asal', 'location' => 'Surabaya']);

    $this->postJson('/api/stock/transfer', [
        'product_id' => $product->id,
        'source_warehouse_id' => $source->id,
        'destination_warehouse_id' => 999,
        'quantity' => 10,
    ])->assertUnprocessable()->assertJsonValidationErrors('destination_warehouse_id');
});
