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
        $rules = $this->rules($account->ownerCompany())->where('kind', $kind);
        $owner = $account instanceof Company;
        $taskRules = (clone $rules)->when(! $owner, fn (Builder $query) => $query->where('employee_id', $account->id));

        return [
            'can_manage' => $owner,
            'integrations' => $owner ? $account->integrations()->where('is_active', true)->orderBy('name')->get(['id', 'name']) : [],
            'employees' => $owner ? $account->employees()->orderBy('name')->get(['id', 'name', 'sections'])
                ->filter(fn (Employee $employee) => $employee->hasSection('automation'))
                ->map->only(['id', 'name'])->values() : [],
            'rules' => $owner ? (clone $rules)->with(['integration:id,name', 'employee:id,name'])->latest('id')->get() : [],
            'runs' => $owner ? AutomationRun::query()->whereIn('automation_rule_id', (clone $rules)->select('id'))->latest('id')->limit(30)->get() : [],
            'tasks' => $this->tasks($taskRules)->where('completed', false)->orderByDesc('amount')->orderBy('id')->simplePaginate(25),
        ];
    }

    public function rules(Company $company): Builder
    {
        return AutomationRule::query()->whereRelation('integration', 'company_id', $company->id);
    }

    public function tasks(Builder $rules): Builder
    {
        return AutomationTask::query()->whereIn('automation_rule_id', $rules->select('id'));
    }
}
