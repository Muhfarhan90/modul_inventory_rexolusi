<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductListRequest;
use App\Http\Resources\ProductStockResource;
use App\Models\Product;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function index(ProductListRequest $request): AnonymousResourceCollection
    {
        $products = Product::query()
            ->with(['stockLedgers' => function (HasMany $query) {
                $query
                    ->selectRaw("MIN(id) as id, product_id, warehouse_id, SUM(CASE WHEN type = 'in' THEN quantity WHEN type = 'out' THEN -quantity WHEN type = 'transfer' THEN quantity ELSE 0 END) as current_stock")
                    ->groupBy('product_id', 'warehouse_id')
                    ->with('warehouse:id,name,location');
            }])
            ->paginate(10);

        return ProductStockResource::collection($products)->additional([
            'success' => true,
            'message' => 'Daftar produk berhasil diambil.',
        ]);
    }
}
