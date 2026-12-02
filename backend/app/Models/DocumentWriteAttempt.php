<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class DocumentWriteAttempt extends Model
{
    public const SENDING = 'sending';
    public const UNKNOWN = 'unknown';
    public const WRITTEN = 'written';
    public const REJECTED = 'rejected';
    public const DOCUMENT = 'document';
    public const UNKNOWN_MESSAGE = '1С не подтвердила запись. Проверьте результат в 1С перед повторной отправкой.';
    public const CONNECTION_MESSAGE = 'Возникла проблема с соединением с 1С. Запись могла сохраниться. Проверьте результат в 1С.';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'in_flight' => 'boolean'];
    }

    public function currentStatus(): string
    {
        return $this->status === self::SENDING && $this->expires_at->isPast() ? self::UNKNOWN : $this->status;
    }

    public function blocksChanges(): bool
    {
        return in_array($this->currentStatus(), [self::SENDING, self::UNKNOWN], true);
    }

    public static function validReference(mixed $value): bool
    {
        return is_string($value) && Str::isUuid($value) && $value !== '00000000-0000-0000-0000-000000000000';
    }
}
