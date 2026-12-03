<?php

namespace App\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

final class TrustedLoginDevice
{
    private const DAYS = 30;

    public function __construct(private readonly AuthService $auth) {}

    public function recognizes(Request $request, Authenticatable $account): bool
    {
        $value = $request->cookie($this->cookieName($account));
        if (! is_string($value)) {
            return false;
        }
        [$expires, $signature] = array_pad(explode('.', $value, 2), 2, '');
        if (! ctype_digit($expires) || (int) $expires <= now()->timestamp) {
            return false;
        }

        return hash_equals($this->signature($account, $expires), $signature);
    }

    public function remember(Request $request, Authenticatable $account): void
    {
        $expires = (string) now()->addDays(self::DAYS)->timestamp;
        Cookie::queue(Cookie::make(
            $this->cookieName($account),
            $expires.'.'.$this->signature($account, $expires),
            self::DAYS * 24 * 60,
            '/',
            null,
            $request->isSecure() || (bool) config('session.secure'),
            true,
            false,
            'lax',
        ));
    }

    public function credentialStamp(Authenticatable $account): string
    {
        return hash_hmac('sha256', 'device-password:'.$account->getAuthPassword(), (string) config('app.key'));
    }

    private function cookieName(Authenticatable $account): string
    {
        return 'trusted_device_'.$this->auth->guardFor($account).'_'.$account->getAuthIdentifier();
    }

    private function signature(Authenticatable $account, string $expires): string
    {
        return hash_hmac('sha256', $this->cookieName($account).':'.$expires.':'.$this->credentialStamp($account), (string) config('app.key'));
    }
}
