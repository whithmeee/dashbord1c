<?php

namespace App\Services\Automation;

use App\Models\AutomationRule;
use App\Models\AutomationRun;
use App\Models\AutomationTask;
use App\Models\Company;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;

class AutomationWorkspace
{
    public function view(Company|Employee $account, string $kind): array
    {
        $rules = $this->rules($account->ownerCompany())->whereIn('kind', AutomationRule::kindsIn($kind));
        $owner = $account instanceof Company;
        $tasks = $this->visibleTasks($account, clone $rules);

        return [
            'can_manage' => $owner,
            'integrations' => $owner ? $account->integrations()->where('is_active', true)->orderBy('name')->get(['id', 'name']) : [],
            'employees' => $owner ? $account->employees()->orderBy('name')->get(['id', 'name', 'sections'])
                ->filter(fn (Employee $employee) => AutomationRule::canAssign($kind, $employee))
                ->map->only(['id', 'name'])->values() : [],
            'rules' => $owner ? (clone $rules)->with(['integration:id,name', 'employee:id,name'])->latest('id')->get() : [],
            'runs' => $owner ? AutomationRun::query()->whereIn('automation_rule_id', (clone $rules)->select('id'))->latest('id')->limit(30)->get() : [],
            'tasks' => $tasks->where('completed', false)->orderByDesc('amount')->orderBy('id')->simplePaginate(25),
        ];
    }

    public function rules(Company $company): Builder
    {
        return AutomationRule::query()->whereRelation('integration', 'company_id', $company->id);
    }

    public function visibleTasks(Company|Employee $account, Builder $rules): Builder
    {
        $query = AutomationTask::query()->whereIn('automation_rule_id', (clone $rules)->select('id'));

        if ($account instanceof Employee) {
            $assignedRules = (clone $rules)->where('employee_id', $account->id)->select('id');
            $query->where(fn (Builder $visible) => $visible->where('assigned_employee_id', $account->id)
                ->orWhere(fn (Builder $fallback) => $fallback->whereNull('assigned_employee_id')
                    ->whereIn('automation_rule_id', $assignedRules)));
        }

        return $query;
    }
}
