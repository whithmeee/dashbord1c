<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['automation_rule_id', 'counterparty_key', 'counterparty', 'amount', 'age', 'open_url', 'details', 'assigned_employee_id', 'related_links'])]
class AutomationTask extends Model
{
    protected function casts(): array
    {
        return ['amount' => 'float', 'age' => 'integer', 'completed' => 'boolean', 'matching' => 'boolean', 'related_links' => 'array'];
    }
}
