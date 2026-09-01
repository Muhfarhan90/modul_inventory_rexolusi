<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StockReportRequest;
use App\Http\Requests\StockSummaryRequest;
use App\Http\Requests\StoreStockRequest;
use App\Http\Requests\TransferStockRequest;
use App\Http\Resources\StockMovementResource;
use App\Http\Resources\ProductSummaryResource;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class StockController extends Controller
{
    public function __construct(private InventoryService $inventoryService) {}

    public function stockIn(StoreStockRequest $request): JsonResponse
    {
        return $this->movementResponse(
            $this->inventoryService->stockIn($request->validated()),
            'Stok in berhasil dicatat.',
        );
    }

    public function stockOut(StoreStockRequest $request): JsonResponse
    {
        try {
            $movement = $this->inventoryService->stockOut($request->validated());
        } catch (ValidationException $exception) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $exception->errors(),
            ], 422);
        }

        return $this->movementResponse($movement, 'Stok out berhasil dicatat.');
    }

    public function transfer(TransferStockRequest $request): JsonResponse
    {
        try {
            $movements = $this->inventoryService->transfer($request->validated());
        } catch (ValidationException $exception) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $exception->errors(),
            ], 422);
        }

        return StockMovementResource::collection([
            $movements[0],
            $movements[1],
        ])
            ->additional([
                'success' => true,
                'message' => 'Transfer stok berhasil dicatat.',
            ])
            ->response()
            ->setStatusCode(201);
    }

    public function report(StockReportRequest $request)
    {
        $data = $request->validated();
        $report = $this->inventoryService->report($data);

        return StockMovementResource::collection($report['movements'])->additional([
            'success' => true,
            'message' => 'Laporan stok berhasil diambil.',
            'summary' => [
                'product_id' => $data['product_id'],
                'warehouse_id' => $data['warehouse_id'],
                'current_stock' => $report['current_stock'],
            ],
        ]);
    }

    public function summary(StockSummaryRequest $request)
    {
        return ProductSummaryResource::collection(
            $this->inventoryService->stockSummary($request->boolean('low_stock'))
        )->additional([
            'success' => true,
            'message' => 'Ringkasan stok berhasil diambil.',
        ]);
    }

    private function movementResponse($movement, string $message): JsonResponse
    {
        return (new StockMovementResource($movement))
            ->additional([
                'success' => true,
                'message' => $message,
            ])
            ->response()
            ->setStatusCode(201);
    }
}
