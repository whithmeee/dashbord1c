<?php

namespace App\Services;

use Illuminate\Http\Client\Response;

class OneCErrorReason
{
    private const LIMIT = 500;

    public function from(Response $response): string
    {
        $body = $response->json();
        $reason = is_array($body) ? $this->fromJson($body) : null;

        return $reason ?? $this->fromText($response->body()) ?? (string) $response->status();
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function fromJson(array $body): ?string
    {
        foreach (['odata.error', 'error'] as $key) {
            $message = $body[$key]['message'] ?? null;
            $reason = is_array($message) ? ($message['value'] ?? null) : $message;

            if (is_string($reason) && trim($reason) !== '') {
                return mb_substr(trim($reason), 0, self::LIMIT);
            }
        }

        return null;
    }

    private function fromText(string $body): ?string
    {
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags($body)) ?? '');

        return $text === '' ? null : mb_substr($text, 0, self::LIMIT);
    }
}
