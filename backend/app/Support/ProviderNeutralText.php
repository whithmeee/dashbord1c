<?php

namespace App\Support;

class ProviderNeutralText
{
    public static function sanitize(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        return preg_replace('/\bdeep[\s-]*seek\b/iu', 'ИИ-помощник', $text) ?? $text;
    }
}
