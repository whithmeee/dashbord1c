<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['automation_rule_id', 'scheduled_at', 'status', 'matches', 'created_tasks', 'closed_tasks', 'waiting', 'complete', 'message'])]
class AutomationRun extends Model
{
    protected function casts(): array
    {
        return ['scheduled_at' => 'immutable_datetime', 'complete' => 'boolean'];
    }
}
