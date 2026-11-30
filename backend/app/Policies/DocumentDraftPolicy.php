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

    public function delete(Authenticatable $account, DocumentDraft $draft): bool
    {
        return $draft->author?->is($account) ?? false;
    }
}
