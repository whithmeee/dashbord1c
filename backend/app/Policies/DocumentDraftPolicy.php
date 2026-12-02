<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\DocumentDraft;
use App\Models\Employee;
use App\Services\Documents\DocumentDraftAccess;
use Illuminate\Contracts\Auth\Authenticatable;

class DocumentDraftPolicy
{
    public function __construct(private readonly DocumentDraftAccess $access) {}

    public function view(Authenticatable $account, DocumentDraft $draft): bool
    {
        return ($account instanceof Company || $account instanceof Employee)
            && $this->access->mayView($account, $draft);
    }

    public function write(Authenticatable $account, DocumentDraft $draft): bool
    {
        $current = $account instanceof Company || $account instanceof Employee ? $account->fresh() : null;

        return $current !== null
            && (! $current instanceof Employee || $current->hasSection('documents'))
            && $current->ownerCompany()->hasVerifiedEmail()
            && $current->ownerCompany()->isSubscriptionActive()
            && $this->view($current, $draft);
    }

    public function reconcile(Authenticatable $account, DocumentDraft $draft): bool
    {
        return $this->write($account, $draft) && ($account instanceof Company || $draft->author?->is($account));
    }

    public function delete(Authenticatable $account, DocumentDraft $draft): bool
    {
        return ($draft->author?->is($account) ?? false) && ! $draft->writeAttempt?->blocksChanges();
    }
}
