<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\DeviceLoginCodeNotification;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

final class DeviceLoginChallenge
{
    private const TABLE = 'device_login_challenges';
    private const SESSION_KEY = 'device_login_challenge';
    private const LIFETIME_MINUTES = 15;
    private const MAX_ATTEMPTS = 5;
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const MAIL_TRANSPORTS = ['smtp', 'sendmail', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun'];

    public function __construct(
        private readonly AuthService $auth,
        private readonly TrustedLoginDevice $devices,
    ) {}

    public function isEnabled(): bool
    {
        return (bool) config('device-approval.enabled');
    }

    public function pendingFor(Request $request, Authenticatable $account): bool
    {
        $id = $request->session()->get(self::SESSION_KEY);

        return is_string($id) && DB::table(self::TABLE)->where('id', $id)
            ->where('account_guard', $this->auth->guardFor($account))
            ->where('account_id', $account->getAuthIdentifier())
            ->where('credential_stamp', $this->devices->credentialStamp($account))
            ->where('expires_at', '>', now())
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->exists();
    }

    public function send(Request $request, Authenticatable $account, string $login): void
    {
        $recipient = config('device-approval.recipient');
        $mailer = config('mail.default');
        $transport = config('mail.mailers.'.$mailer.'.transport');
        abort_unless(is_string($recipient) && filter_var($recipient, FILTER_VALIDATE_EMAIL)
            && in_array($transport, self::MAIL_TRANSPORTS, true), 503, 'Отправка кода временно недоступна.');

        $guard = $this->auth->guardFor($account);
        $accountId = $account->getAuthIdentifier();
        abort_unless(Cache::add("device-login-mail:{$guard}:{$accountId}", true, 60), 429, 'Код уже отправлялся. Повторите вход через минуту.');

        $code = $this->code();
        $id = (string) Str::uuid();
        DB::table(self::TABLE)->where('expires_at', '<=', now())->delete();
        DB::table(self::TABLE)->insert([
            'id' => $id,
            'account_guard' => $guard,
            'account_id' => $accountId,
            'credential_stamp' => $this->devices->credentialStamp($account),
            'code_hash' => $this->hash($id, $code),
            'expires_at' => now()->addMinutes(self::LIFETIME_MINUTES),
        ]);

        try {
            Notification::route('mail', $recipient)->notify(
                new DeviceLoginCodeNotification($code, $login, $this->auth->typeOf($account), self::LIFETIME_MINUTES),
            );
        } catch (Throwable $error) {
            DB::table(self::TABLE)->where('id', $id)->delete();
            Log::warning('auth.device_code_delivery_failed', ['exception' => $error::class]);
            abort(503, 'Не удалось отправить код. Повторите вход позже.');
        }
        $request->session()->put(self::SESSION_KEY, $id);
    }

    public function verify(Request $request, string $code): ?Authenticatable
    {
        $id = $request->session()->get(self::SESSION_KEY);
        if (! $this->isEnabled() || ! is_string($id)) {
            return null;
        }

        return DB::transaction(function () use ($id, $code): ?Authenticatable {
            $query = DB::table(self::TABLE)->where('id', $id);
            $challenge = (clone $query)->where('expires_at', '>', now())->lockForUpdate()->first();
            if ($challenge === null || $challenge->attempts >= self::MAX_ATTEMPTS) {
                return null;
            }

            if (! hash_equals($challenge->code_hash, $this->hash($id, strtoupper($code)))) {
                $query->increment('attempts');

                return null;
            }

            $query->delete();
            $account = Auth::guard($challenge->account_guard)->getProvider()->retrieveById($challenge->account_id);
            if ($account === null || ($account instanceof User && ! $account->isAdmin())
                || ! hash_equals($challenge->credential_stamp, $this->devices->credentialStamp($account))) {
                return null;
            }

            return $account;
        });
    }

    public function clear(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }

    private function code(): string
    {
        $code = '';
        for ($position = 0; $position < 6; $position++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }

    private function hash(string $id, string $code): string
    {
        return hash_hmac('sha256', 'device-code:'.$id.':'.$code, (string) config('app.key'));
    }
}
