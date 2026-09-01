<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StockReportRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
        ];
    }
}
