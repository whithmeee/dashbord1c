<?php

namespace App\Http\Requests;

use App\Models\AutomationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateAutomationRuleRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'kind' => ['sometimes', 'required', Rule::in(AutomationRule::KINDS)],
            'integration_id' => ['required', 'integer'],
            'employee_id' => ['present', 'nullable', 'integer'],
            'minimum_amount' => ['exclude_if:kind,data_quality', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
            'age' => ['exclude_if:kind,data_quality', 'required', 'integer', Rule::in([30, 60, 90])],
            'time' => ['required', 'date_format:H:i'],
            'weekdays' => ['required', 'boolean'],
            'timezone' => ['required', 'timezone:all', 'max:64'],
        ];
    }
}
