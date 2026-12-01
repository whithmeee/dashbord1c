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
            'data.reconciliation_side' => ['sometimes', 'string', Rule::in(['sender', 'recipient'])],
            'data.number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'data.date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'data.total' => ['sometimes', 'nullable', 'numeric'],
            'data.vat_total' => ['sometimes', 'nullable', 'numeric'],
            'data.warehouse_key' => ['sometimes', 'nullable', 'string'],
            'data.transfer' => ['sometimes', 'array:source_key,destination_key,source_name,destination_name'],
            'data.transfer.source_key' => ['nullable', 'string', 'max:64'],
            'data.transfer.destination_key' => ['nullable', 'string', 'max:64'],
            'data.transfer.source_name' => ['nullable', 'string', 'max:255'],
            'data.transfer.destination_name' => ['nullable', 'string', 'max:255'],
            'data.base_document' => ['sometimes', 'array'],
            'data.base_document.number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'data.base_document.date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'data.base_document.chosen_key' => ['sometimes', 'nullable', 'string', 'max:64'],
            ...$this->partyRules('counterparty'),
            ...$this->partyRules('buyer'),
            'data.cash' => ['sometimes', 'array'],
            'data.cash.cash_key' => ['sometimes', 'nullable', 'string', 'max:64'],
            'data.cash.operation' => ['sometimes', 'nullable', 'string', 'max:32'],
            'data.cash.base' => ['sometimes', 'nullable', 'string', 'max:500'],
            'data.cash.purpose' => ['sometimes', 'nullable', 'string', 'max:500'],
            'data.cash.application' => ['sometimes', 'nullable', 'string', 'max:500'],
            'data.cash.vat_rate' => ['sometimes', 'nullable', 'string', 'max:20'],
            'data.contract' => ['sometimes', 'array'],
            'data.contract.chosen_key' => ['sometimes', 'nullable', 'string', 'max:64'],
            'data.items' => ['sometimes', 'array', 'max:50'],
            'data.items.*' => ['array'],
        ];
    }

    private function partyRules(string $party): array
    {
        return [
            "data.{$party}" => ['sometimes', 'array'],
            "data.{$party}.name" => ['sometimes', 'nullable', 'string'],
            "data.{$party}.inn" => ['sometimes', 'nullable', 'string'],
            "data.{$party}.kpp" => ['sometimes', 'nullable', 'string'],
            "data.{$party}.chosen_key" => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }
}
