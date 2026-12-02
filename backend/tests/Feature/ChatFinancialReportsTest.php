<?php

namespace Tests\Feature;

use App\Exceptions\OneCException;
use App\Models\Chat;
use App\Models\Company;
use App\Models\Integration;
use App\Services\OneCCashFlowReader;
use App\Services\OneCSalesReader;
use App\Services\SalesComparison;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ChatFinancialReportsTest extends TestCase
{
    use RefreshDatabase;

    private const RUB = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';

    private Chat $chat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2));
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();
        $this->chat = Chat::factory()->for($integration)->for($company, 'author')->create();
        $this->actingAs($company, 'company');
        Http::fake(['*' => Http::response(['value' => [['Ref_Key' => self::RUB, 'Description' => 'руб.']]])]);
    }

    public function test_comparison_keeps_buyer_data_when_the_product_source_fails(): void
    {
        $this->mock(OneCSalesReader::class)->shouldReceive('documents')->once()->andReturn([['ВалютаДокумента_Key' => self::RUB]]);
        $comparison = $this->mock(SalesComparison::class);
        $comparison->shouldReceive('report')->once()->andReturn([
            'previous_period' => ['from' => '2026-10-02', 'to' => '2026-10-31'],
            'current_amount' => '100.00', 'previous_amount' => '300.00', 'change_amount' => '-200.00',
            'buyers' => ['up' => [], 'down' => [['key' => self::RUB, 'name' => 'Покупатель', 'change_amount' => '-200.00']]],
        ]);
        $comparison->shouldReceive('products')->once()->andThrow(new OneCException('Недоступно'));

        $this->ask('Почему упали продажи за ноябрь?')->assertCreated()
            ->assertJsonPath('content', fn ($text) => str_contains($text, '-200,00') && str_contains($text, 'from=2026-11-01&to=2026-11-30&currency_key='))
            ->assertJsonPath('widget.rows.0.name', 'Покупатель')
            ->assertJsonPath('widget.note', fn ($text) => str_contains($text, 'разбивку по товарам из 1С получить не удалось') || str_contains($text, 'Разбивку по товарам из 1С получить не удалось'));
    }

    public function test_posted_bank_payments_are_calculated_without_the_sales_or_model_toolchains(): void
    {
        $this->mock(OneCCashFlowReader::class)->shouldReceive('payments')->once()->andReturn([
            ['ВалютаДокумента_Key' => self::RUB, 'СуммаДокумента' => '120.25'],
            ['ВалютаДокумента_Key' => self::RUB, 'СуммаДокумента' => '10.05'],
            ['ВалютаДокумента_Key' => null, 'СуммаДокумента' => '77.00'],
        ]);

        $this->ask('Сколько мы заплатили за ноябрь?')->assertCreated()
            ->assertJsonPath('widget.rows.0.amount', '130.30')
            ->assertJsonPath('widget.rows.1.amount', null);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'api.deepseek.com'));
    }

    private function ask(string $text): TestResponse
    {
        return $this->postJson("/api/chats/{$this->chat->id}/messages", ['content' => $text]);
    }
}
