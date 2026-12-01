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
            'minimum_amount' => ['exclude_if:kind,data_quality,data_quality_duplicates,unf_orders,documents,documents_duplicates,month_close', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
            'age' => ['exclude_if:kind,data_quality,data_quality_duplicates,unf_orders,receivables_unpaid,documents,documents_duplicates,month_close', 'required', 'integer', Rule::in([30, 60, 90])],
            'order_status_key' => ['exclude_unless:kind,unf_orders', 'required', 'uuid'],
            'waiting_days' => ['exclude_unless:kind,unf_orders', 'required', 'integer', 'between:1,365'],
            'order_assignees' => ['exclude_unless:kind,unf_orders', 'sometimes', 'array', 'max:100'],
            'order_assignees.*' => ['array:manager_key,employee_id'],
            'order_assignees.*.manager_key' => ['required', 'uuid', 'distinct:ignore_case'],
            'order_assignees.*.employee_id' => ['required', 'integer'],
            'closing_day' => ['exclude_unless:kind,month_close', 'required', 'integer', 'between:1,31'],
            'time' => ['required', 'date_format:H:i'],
            'weekdays' => ['required', 'boolean'],
            'timezone' => ['required', 'timezone:all', 'max:64'],
        ];
    }
}
