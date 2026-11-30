<?php

namespace App\Services\Documents;

use App\Models\AutomationRule;
use App\Models\Company;
use App\Models\DocumentDraft;
use App\Models\Employee;
use App\Services\Automation\AutomationWorkspace;
use Illuminate\Database\Eloquent\Builder;

class DocumentDraftAccess
{
    public function __construct(private readonly AutomationWorkspace $automation) {}

    public function visibleTo(Company|Employee $account): Builder
    {
        return DocumentDraft::query()->where(function (Builder $query) use ($account): void {
            $query->whereMorphedTo('author', $account);
            if ($account instanceof Company || $account->hasSection('automation')) {
                $ids = $this->assignedTasks($account)->pluck('counterparty_key')->all();
                $query->orWhere(fn (Builder $assigned) => $assigned
                    ->whereIntegerInRaw('id', $ids)
                    ->whereRelation('integration', 'company_id', $account->ownerCompany()->id));
            }
        });
    }

    public function mayView(Company|Employee $account, DocumentDraft $draft): bool
    {
        if ($draft->author?->is($account)) {
            return true;
        }

        return ($account instanceof Company || $account->hasSection('automation'))
            && $draft->integration->company_id === $account->ownerCompany()->id
            && $this->assignedTasks($account)->where('counterparty_key', (string) $draft->id)->exists();
    }

    private function assignedTasks(Company|Employee $account): Builder
    {
        $rules = $this->automation->rules($account->ownerCompany())->where('kind', AutomationRule::DOCUMENTS);

        return $this->automation->visibleTasks($account, $rules);
    }
}
