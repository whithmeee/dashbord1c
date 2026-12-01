<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SalesComparisonRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'integration_id' => ['required', 'integer'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'currency_key' => ['required', 'string', 'max:64'],
            'section' => ['sometimes', 'string', 'in:summary,products'],
            'group_by' => ['sometimes', 'string', 'in:group,product'],
        ];
    }
}
