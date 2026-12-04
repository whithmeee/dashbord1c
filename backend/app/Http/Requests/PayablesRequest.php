<?php

namespace App\Http\Requests;

use App\Services\Payables\PayablesReport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PayablesRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'integration_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
            'organization' => ['nullable', 'uuid'],
            'search' => ['nullable', 'string', 'max:120'],
            'sort' => ['sometimes', Rule::in(PayablesReport::SORTS)],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'between:1,10000'],
            'refresh' => ['sometimes', 'boolean'],
        ];
    }
}
