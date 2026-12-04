<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\Company;
use App\Models\Integration;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class MonthCloseBalancesTest extends TestCase
{
    use RefreshDatabase;

    private const ORGANIZATION = '11111111-1111-4111-8111-111111111111';

    private const ACCOUNT_26 = '26111111-1111-4111-8111-111111111111';

    private const DEBIT_90 = '90111111-1111-4111-8111-111111111111';

    private const CREDIT_90 = '90222222-2222-4222-8222-222222222222';

    private const ACCOUNT_91 = '91111111-1111-4111-8111-111111111111';

    private const STOCK = 'AccumulationRegister_ЗапасыНаСкладах';

    public function test_accounting_uses_net_balances_per_organization_and_the_same_check_in_chat(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-04'));
        $integration = $this->integration();
        $this->fake([
            'ChartOfAccounts_Хозрасчетный' => [
                ['Ref_Key' => self::ACCOUNT_26, 'Code' => '26'],
                ['Ref_Key' => self::DEBIT_90, 'Code' => '90.01'],
                ['Ref_Key' => self::CREDIT_90, 'Code' => '90.09'],
                ['Ref_Key' => self::ACCOUNT_91, 'Code' => '91'],
            ],
            'AccountingRegister_Хозрасчетный' => [
                $this->balance(self::ACCOUNT_26, '300', '0'),
                $this->balance(self::DEBIT_90, '0', '12000'),
                $this->balance(self::CREDIT_90, '12000', '0'),
                $this->balance(self::ACCOUNT_91, '0', '75'),
            ],
            'Catalog_Организации' => [['Ref_Key' => self::ORGANIZATION, 'Description' => 'Первая организация']],
        ]);

        $path = '/api/month-close/checks/accounting_balances';
        $query = "?integration_id={$integration->id}&month=2026-09";
        $this->getJson($path.$query)->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('items.0.entity_label', 'Счёт 26')
            ->assertJsonPath('items.0.amount', 300)
            ->assertJsonPath('items.1.entity_label', 'Счёт 91');
        $this->get($path.'/export'.$query)->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $chat = Chat::factory()->for($integration)->for($integration->company, 'author')->create();
        $this->postJson("/api/chats/{$chat->id}/messages", ['content' => 'Проверь прошлый месяц перед закрытием'])
            ->assertCreated()->assertJsonPath('widget.title', 'Закрытие месяца 2026-09')
            ->assertJsonFragment(['check' => 'Незакрытые счета 26, 90 и 91', 'status' => 'Критично', 'count' => 2]);

        Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), "Balance(Period=datetime'2026-10-01T00:00:00'"));
        Http::assertNotSent(fn (Request $request): bool => $request->method() !== 'GET');
    }

    public function test_unf_flags_negative_stock_and_keeps_positive_stock_out_of_the_report(): void
    {
        $integration = $this->integration();
        $dimension = ['Номенклатура_Key' => self::ACCOUNT_26, 'СтруктурнаяЕдиница_Key' => self::ORGANIZATION];
        $this->fake([
            self::STOCK => [
                $dimension + ['КоличествоBalance' => '-1.250'],
                $dimension + ['КоличествоBalance' => 2],
            ],
            'Catalog_Номенклатура' => [['Ref_Key' => self::ACCOUNT_26, 'Description' => 'Товар']],
            'Catalog_СтруктурныеЕдиницы' => [['Ref_Key' => self::ORGANIZATION, 'Description' => 'Склад']],
        ], unf: true);

        $this->getJson("/api/month-close/checks/negative_stock?integration_id={$integration->id}&month=2026-09")
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('items.0.entity_label', 'Товар')
            ->assertJsonPath('items.0.message', 'Склад · Остаток: -1,250');
    }

    private function integration(): Integration
    {
        $company = Company::factory()->create();
        $this->actingAs($company, 'company');

        return Integration::factory()->for($company)->create(['odata_url' => 'https://balances.test/odata/standard.odata']);
    }

    private function balance(string $account, string $debit, string $credit): array
    {
        return ['Account_Key' => $account, 'Организация_Key' => self::ORGANIZATION, 'СуммаBalanceDr' => $debit, 'СуммаBalanceCr' => $credit];
    }

    private function fake(array $entities, bool $unf = false): void
    {
        $types = $sets = '';
        foreach (array_diff(array_keys($entities), ['Catalog_Организации', 'Catalog_Номенклатура']) as $entity) {
            $types .= '<EntityType Name="'.$entity.'"><Property Name="Ref_Key" Type="Edm.Guid"/></EntityType>';
            $sets .= '<EntitySet Name="'.$entity.'" EntityType="StandardODATA.'.$entity.'"/>';
        }
        $metadata = str_replace(['<EntityContainer ', '</EntityContainer>'], [$types.'<EntityContainer ', $sets.'</EntityContainer>'], FakeAccountingBase::METADATA);
        if ($unf) {
            $metadata = str_replace('ПоступлениеТоваровУслуг', 'ПриходнаяНакладная', $metadata);
        }
        Http::fake(function (Request $request) use ($metadata, $entities) {
            $url = urldecode($request->url());
            if (str_contains($url, '$metadata')) {
                return Http::response($metadata);
            }
            foreach ($entities as $entity => $rows) {
                if (str_contains($url, '/'.$entity.'?') || str_contains($url, '/'.$entity.'/Balance(')) {
                    return Http::response(['value' => $rows]);
                }
            }

            return Http::response(['value' => []]);
        });
    }
}
