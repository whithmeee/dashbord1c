<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['company_id', 'name', 'odata_url', 'login', 'password', 'config_name', 'is_active'])]
#[Hidden(['password'])]
class Integration extends Model
{
    use HasFactory;

    public function onecCacheKey(string $suffix): string
    {
        $connection = serialize([$this->odata_url, $this->login, $this->getAttributes()['password'] ?? null]);
        $fingerprint = hash('sha256', $connection);

        return "onec:{$this->id}:{$fingerprint}:{$suffix}";
    }

    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function chats(): HasMany
    {
        return $this->hasMany(Chat::class);
    }
}
