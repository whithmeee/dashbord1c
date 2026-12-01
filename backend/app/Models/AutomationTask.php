<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['automation_rule_id', 'counterparty_key', 'counterparty', 'amount', 'age', 'open_url', 'details', 'assigned_employee_id', 'related_links'])]
class AutomationTask extends Model
{
    public function documents(): BelongsToMany
    {
        return $this->belongsToMany(DocumentDraft::class, 'automation_task_documents');
    }

    protected function casts(): array
    {
        return ['amount' => 'float', 'age' => 'integer', 'completed' => 'boolean', 'matching' => 'boolean', 'related_links' => 'array'];
    }
}
