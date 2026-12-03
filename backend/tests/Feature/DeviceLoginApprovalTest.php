<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Notifications\DeviceLoginCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DeviceLoginApprovalTest extends TestCase
{
    use RefreshDatabase;

    private const APPROVER = 'approver@example.test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['device-approval.enabled' => true, 'device-approval.recipient' => self::APPROVER, 'mail.default' => 'smtp']);
        Notification::fake();
    }

    public function test_a_new_browser_only_gets_a_session_after_the_approver_code(): void
    {
        $company = Company::factory()->create(['password' => 'password-1234']);
        $login = ['login' => $company->email, 'password' => 'password-1234'];

        $this->postJson('/auth/login', $login)->assertAccepted()
            ->assertJsonPath('type', 'device_verification_required')->assertJsonMissingPath('account');
        $this->assertGuest('company');
        $this->getJson('/auth/me')->assertUnauthorized();
        $this->postJson('/auth/login', $login)->assertAccepted();
        Notification::assertCount(1);

        $code = $this->code();
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{6}$/', $code);
        $cookie = $this->postJson('/auth/device/verify', ['code' => strtolower($code)])
            ->assertOk()->assertJsonPath('account.id', $company->id)->assertCookie("trusted_device_company_{$company->id}")
            ->getCookie("trusted_device_company_{$company->id}");

        $this->postJson('/auth/device/verify', ['code' => $code])->assertUnprocessable();
        $this->postJson('/auth/logout')->assertOk();
        Auth::forgetGuards();
        $this->withCredentials()->withCookie($cookie->getName(), $cookie->getValue())->postJson('/auth/login', $login)->assertOk();
        Notification::assertCount(1);

        $this->postJson('/auth/logout')->assertOk();
        Auth::forgetGuards();
        $this->travel(31)->days();
        $this->withCredentials()->withCookie($cookie->getName(), $cookie->getValue())->postJson('/auth/login', $login)->assertAccepted();
        Notification::assertCount(2);
    }

    public function test_wrong_attempts_exhaust_the_code_without_signing_in(): void
    {
        $company = Company::factory()->create(['password' => 'password-1234']);
        $this->postJson('/auth/login', ['login' => $company->email, 'password' => 'password-1234'])->assertAccepted();
        $code = $this->code();
        $wrongCode = $code === 'AAAAAA' ? 'BBBBBB' : 'AAAAAA';

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/auth/device/verify', ['code' => $wrongCode])->assertUnprocessable()->assertJsonValidationErrors('code');
        }

        $this->postJson('/auth/device/verify', ['code' => $code])->assertUnprocessable();
        $this->assertGuest('company');
    }

    public function test_expired_code_does_not_sign_in(): void
    {
        $company = Company::factory()->create(['password' => 'password-1234']);
        $this->postJson('/auth/login', ['login' => $company->email, 'password' => 'password-1234'])->assertAccepted();
        $code = $this->code();
        $this->travel(16)->minutes();

        $this->postJson('/auth/device/verify', ['code' => $code])->assertUnprocessable();
        $this->assertGuest('company');
    }

    public function test_password_reset_invalidates_the_trusted_cookie(): void
    {
        $company = Company::factory()->create(['password' => 'password-1234']);
        $credentials = ['login' => $company->email, 'password' => 'password-1234'];
        $this->postJson('/auth/login', $credentials)->assertAccepted();
        $cookie = $this->postJson('/auth/device/verify', ['code' => $this->code()])->assertOk()
            ->getCookie("trusted_device_company_{$company->id}");
        $this->postJson('/auth/logout')->assertOk();
        Auth::forgetGuards();
        $company->update(['password' => 'new-password-1234']);
        $this->travel(61)->seconds();

        $this->withCredentials()->withCookie($cookie->getName(), $cookie->getValue())->postJson(
            '/auth/login', array_replace($credentials, ['password' => 'new-password-1234']),
        )->assertAccepted();
        $this->assertGuest('company');
    }

    public function test_log_mailer_does_not_log_a_live_code_or_sign_in(): void
    {
        config(['mail.default' => 'log']);
        $company = Company::factory()->create(['password' => 'password-1234']);

        $this->postJson('/auth/login', ['login' => $company->email, 'password' => 'password-1234'])->assertServiceUnavailable();
        $this->assertGuest('company');
        Notification::assertNothingSent();
    }

    private function code(): string
    {
        $code = null;
        Notification::assertSentOnDemand(DeviceLoginCodeNotification::class, function ($notification, $channels, AnonymousNotifiable $recipient) use (&$code): bool {
            $code = $notification->code;

            return $recipient->routeNotificationFor('mail') === self::APPROVER;
        });

        return $code;
    }
}
