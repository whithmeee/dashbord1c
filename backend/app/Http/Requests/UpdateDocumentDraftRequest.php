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
            ...$this->partyRules('counterparty'),
            ...$this->partyRules('buyer'),
            'data.items' => ['sometimes', 'array', 'max:50'],
            'data.items.*' => ['array'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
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
