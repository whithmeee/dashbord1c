<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\LoginRequest;
use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeActivity;
use App\Services\AuthService;
use App\Services\DeviceLoginChallenge;
use App\Services\EmailVerificationService;
use App\Services\EmployeeActivityService;
use App\Services\TrustedLoginDevice;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const CODE_RESEND_COOLDOWN_SECONDS = 60;

    public function __construct(
        private readonly AuthService $auth,
        private readonly DeviceLoginChallenge $challenge,
        private readonly TrustedLoginDevice $devices,
        private readonly EmailVerificationService $verification,
        private readonly EmployeeActivityService $activity,
    ) {}

    public function login(LoginRequest $request): array|JsonResponse
    {
        $login = $request->validated('login');
        $account = $this->auth->attempt($login, $request->validated('password'));

        if ($account === null) {
            throw ValidationException::withMessages(['login' => [trans('auth.failed')]]);
        }

        if ($this->challenge->isEnabled() && ! $this->devices->recognizes($request, $account)) {
            if (! $this->challenge->pendingFor($request, $account)) {
                $this->auth->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                $this->challenge->send($request, $account, $login);
            }

            return response()->json(['type' => 'device_verification_required'], 202);
        }

        return $this->completeLogin($request, $account);
    }

    public function verifyDevice(Request $request): array
    {
        $input = $request->validate(['code' => ['required', 'string', 'regex:/^[A-Za-z2-9]{6}$/D']]);
        $account = $this->challenge->verify($request, $input['code']);
        if ($account === null) {
            throw ValidationException::withMessages([
                'code' => ['Код неверный или больше не действует. Если он истёк, войдите заново для получения нового кода.'],
            ]);
        }

        $result = $this->completeLogin($request, $account);
        $this->devices->remember($request, $account);

        return $result;
    }

    public function logout(Request $request): JsonResponse
    {
        $account = $request->user();
        if ($account instanceof Employee) {
            $this->activity->record($account, EmployeeActivity::LOGOUT);
            $account->forceFill(['last_seen_at' => null])->saveQuietly();
        }

        $this->auth->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Вы вышли из системы.']);
    }

    public function me(Request $request): array
    {
        return $this->auth->payload($request->user());
    }

    public function changePassword(ChangePasswordRequest $request): array
    {
        $account = $request->user();
        $account->forceFill(['password' => $request->validated('password')])->save();
        Auth::guard($this->auth->guardFor($account))->logoutOtherDevices($request->validated('password'));

        return $this->auth->payload($account);
    }

    private function completeLogin(Request $request, Authenticatable $account): array
    {
        $this->challenge->clear($request);
        $this->auth->login($account);
        $request->session()->regenerate();

        if ($account instanceof Employee) {
            $this->activity->record($account, EmployeeActivity::LOGIN);
        }

        if ($account instanceof Company && ! $account->hasVerifiedEmail()
            && Cache::add("verification-code:{$account->id}", true, self::CODE_RESEND_COOLDOWN_SECONDS)) {
            $this->verification->sendCode($account);
        }

        return $this->auth->payload($account);
    }
}
