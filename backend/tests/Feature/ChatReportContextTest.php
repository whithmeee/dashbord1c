<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Integration;
use App\Services\ChatReportQuestion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ChatReportContextTest extends TestCase
{
    use RefreshDatabase;

    private const ONE = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';

    private const TWO = 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb';

    private const SNAPSHOT = 'cccccccc-cccc-cccc-cccc-cccccccccccc';

    public function test_debt_questions_keep_month_filters_and_the_first_buyer_within_the_chat(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 2));
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create(['odata_url' => 'https://onec.test/odata/standard.odata']);
        $chat = Chat::factory()->for($integration)->for($company, 'author')->create();
        $this->actingAs($company, 'company');
        Http::preventStrayRequests();
        $this->report($integration, '2026-11', 125000, 110000);
        $this->report($integration, '2026-10', 160000, 50000);

        $this->ask($chat, 'Кто нам должен за ноябрь?')->assertCreated()
            ->assertJsonPath('widget.rows_total', 2)
            ->assertJsonPath('widget.rows.0.buyer', 'ООО Первый')
            ->assertJsonMissingPath('widget.chat_report');
        $this->ask($chat, 'А за октябрь?')->assertCreated()
            ->assertJsonPath('widget.rows.0.balance', 160000);
        $this->ask($chat, 'Покажи только больше 100 тысяч')->assertCreated()
            ->assertJsonPath('widget.rows_total', 1)
            ->assertJsonPath('widget.rows.0.balance', 160000);
        $this->ask($chat, 'У кого из них есть аванс?')->assertCreated()
            ->assertJsonPath('widget.rows.0.advance', 1000)
            ->assertJsonPath('widget.rows_total', 1);
        $this->ask($chat, 'Открой первого покупателя в 1С')->assertCreated()
            ->assertJsonPath('widget', null)
            ->assertJsonPath('content', fn ($text) => str_contains($text, '#e1cib/data/Catalog.Контрагенты'));
        $this->ask($chat, 'Из чего сложилась первая сумма?')->assertCreated()
            ->assertJsonPath('content', fn ($text) => str_contains($text, '160 000,00') && str_contains($text, '2026-10'));
        Http::assertNothingSent();
    }

    public function test_employee_without_receivables_access_cannot_use_the_chat_report(): void
    {
        $company = Company::factory()->create();
        $employee = Employee::factory()->for($company)->create(['sections' => ['chat']]);
        $integration = Integration::factory()->for($company)->create();
        $chat = Chat::factory()->for($integration)->for($employee, 'author')->create();
        $this->actingAs($employee, 'employee');
        Http::preventStrayRequests();

        $this->ask($chat, 'Кто нам должен?')->assertCreated()
            ->assertJsonPath('content', 'Для этого отчёта нужен доступ к соответствующему разделу кабинета.')
            ->assertJsonPath('widget', null);
        Http::assertNothingSent();
    }

    public function test_a_day_number_in_a_follow_up_is_kept_as_a_date(): void
    {
        $reader = app(ChatReportQuestion::class);
        $today = CarbonImmutable::parse('2026-12-02');
        $first = $reader->parse('Кому мы должны за октябрь?', null, $today);
        $next = $reader->parse('А на 1 ноября?', $first, $today);

        $this->assertSame('2026-11-01', $next['date']);
        $this->assertArrayNotHasKey('action', $next);
    }

    private function ask(Chat $chat, string $text): TestResponse
    {
        return $this->postJson("/api/chats/{$chat->id}/messages", ['content' => $text]);
    }

    private function report(Integration $integration, string $month, int $first, int $second): void
    {
        $positions = [
            self::ONE => $this->position(self::ONE, 'ООО Первый', $first, 1000),
            self::TWO => $this->position(self::TWO, 'ООО Второй', $second, 0),
        ];
        Cache::put($integration->onecCacheKey('receivables:v4:'.$month), [
            'debt' => ['positions' => $positions], 'basis' => 'settlements', 'snapshot_id' => self::SNAPSHOT,
        ]);
    }

    private function position(string $key, string $name, int $outstanding, int $advance): array
    {
        return [
            'counterparty_key' => $key, 'counterparty' => $name, 'outstanding' => $outstanding,
            'opening' => $outstanding, 'shipped' => 0, 'paid' => 0,
            'settlement' => ['debt' => $outstanding, 'advance' => $advance, 'due' => $outstanding - $advance],
        ];
    }
}
