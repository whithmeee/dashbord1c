<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatInvoiceChoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_chat_offers_directions_and_keeps_the_request_after_selection(): void
    {
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();
        $chat = Chat::factory()->for($company, 'author')->for($integration)->create();
        $this->actingAs($company, 'company');
        Http::preventStrayRequests();
        $url = "/api/chats/{$chat->id}/messages";
        $request = 'Сделай счёт по Ромашке на 120 000 рублей';

        $this->postJson($url, ['content' => $request])->assertCreated()
            ->assertJsonPath('choices', ['Выставить счёт покупателю', 'Внести счёт от поставщика'])
            ->assertJsonPath('widget', null);

        $this->getJson($url)->assertOk()
            ->assertJsonPath('1.choices.0', 'Выставить счёт покупателю');

        $this->postJson($url, ['content' => 'Внести счёт от поставщика'])->assertCreated()
            ->assertJsonMissingPath('choices')
            ->assertJsonPath('content', fn ($text) => str_contains($text, 'счёт на оплату от поставщика') && str_contains($text, '120 000 рублей'));

        $this->assertSame($request, $chat->messages()->latest('id')->firstOrFail()->widget['chat_invoice']['request']);
        $this->postJson($url, ['content' => 'Выставь счёт ООО Альфа на 5000 рублей'])->assertCreated()
            ->assertJsonPath('choices.0', 'Выставить счёт покупателю');
        $this->postJson($url, ['content' => 'Подготовь счёт покупателю ООО Альфа на 5000 рублей'])->assertCreated()
            ->assertJsonMissingPath('choices')
            ->assertJsonPath('content', fn ($text) => str_contains($text, 'счёт на оплату покупателю'));
        Http::assertNothingSent();
    }
}
