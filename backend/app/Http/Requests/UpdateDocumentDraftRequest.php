<?php

namespace App\Http\Requests;

use App\Services\Documents\Kinds\DocumentKinds;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDocumentDraftRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'data' => ['required', 'array'],
            'data.type' => ['sometimes', 'string', Rule::in(DocumentKinds::keys())],
            'data.number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'data.date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'data.total' => ['sometimes', 'nullable', 'numeric'],
            'data.warehouse_key' => ['sometimes', 'nullable', 'string'],
            'data.counterparty' => ['sometimes', 'array'],
            'data.buyer' => ['sometimes', 'array'],
            'data.items' => ['sometimes', 'array', 'max:50'],
            'data.items.*' => ['array'],
        ];
    }
}
