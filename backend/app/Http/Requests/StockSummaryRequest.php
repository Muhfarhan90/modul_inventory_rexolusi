<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StockSummaryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'low_stock' => ['nullable', 'boolean'],
        ];
    }
}
