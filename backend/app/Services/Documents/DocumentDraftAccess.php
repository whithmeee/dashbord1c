<?php

namespace App\Services\Documents;

use App\Models\AutomationRule;
use App\Models\Company;
use App\Models\DocumentDraft;
use App\Models\Employee;
use App\Services\Automation\AutomationWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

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
                    ->where(fn (Builder $documents) => $documents
                        ->whereIntegerInRaw('id', $ids)
                        ->orWhereIn('id', $this->assignedDuplicateDocuments($account)))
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
            && ($this->assignedTasks($account)->where('counterparty_key', (string) $draft->id)->exists()
                || $this->assignedDuplicateDocuments($account)->where('document_draft_id', $draft->id)->exists());
    }

    private function assignedDuplicateDocuments(Company|Employee $account): QueryBuilder
    {
        $rules = $this->automation->rules($account->ownerCompany())->where('kind', AutomationRule::DUPLICATE_DOCUMENTS);
        $tasks = $this->automation->visibleTasks($account, $rules)->where('matching', true);

        return DB::table('automation_task_documents')->select('document_draft_id')
            ->whereIn('automation_task_id', $tasks->select('id'));
    }

    private function assignedTasks(Company|Employee $account): Builder
    {
        $rules = $this->automation->rules($account->ownerCompany())->where('kind', AutomationRule::DOCUMENTS);

        return $this->automation->visibleTasks($account, $rules);
    }
}
