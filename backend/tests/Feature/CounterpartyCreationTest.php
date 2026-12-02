<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class CounterpartyCreationTest extends TestCase
{
    use RefreshDatabase;

    private bool $supplierExists = false;

    private ?array $rejection = null;

    private array $unknownTypes = [];

    private array $enumMembers = [];

    private int $documentId;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::factory()->create();
        Integration::factory()->for($company)->create(['odata_url' => 'https://base.test/odata']);
        $this->actingAs($company, 'company');
    }

    private function metadata(): string
    {
        $enum = $this->enumMembers === [] ? '' : '<EnumType Name="ЮридическоеФизическоеЛицо" UnderlyingType="Edm.Int32">'
            .implode('', array_map(fn (string $member): string => '<Member Name="'.$member.'"/>', $this->enumMembers)).'</EnumType>';

        return str_replace(
            '<EntityType Name="Catalog_Контрагенты"><Property Name="Ref_Key" Type="Edm.Guid"/><Property Name="ИНН" Type="Edm.String"/>',
            $enum.'<EntityType Name="Catalog_Контрагенты"><Property Name="Ref_Key" Type="Edm.Guid"/><Property Name="ИНН" Type="Edm.String"/>'
            .'<Property Name="КПП" Type="Edm.String"/><Property Name="НаименованиеПолное" Type="Edm.String"/><Property Name="ЮридическоеФизическоеЛицо" Type="Edm.String"/>',
            FakeAccountingBase::METADATA,
        );
    }

    private function fakeBase(array $document): void
    {
        Http::fake(function (Request $request) use ($document) {
            $url = urldecode($request->url());

            return match (true) {
                str_contains($url, 'deepseek') => Http::response(['choices' => [['message' => ['content' => json_encode($document, JSON_UNESCAPED_UNICODE)]]]]),
                str_contains($url, '$metadata') => Http::response($this->metadata()),
                $request->method() === 'POST' && in_array($type = $request->data()['ЮридическоеФизическоеЛицо'] ?? '', $this->unknownTypes, true) => Http::response(['odata.error' => ['code' => 'x', 'message' => ['lang' => 'ru', 'value' => "Перечисление 'ЮридическоеФизическоеЛицо' не содержит элемент '{$type}'."]]], 400),
                $request->method() === 'POST' && $this->rejection !== null => Http::response($this->rejection, 400),
                $request->method() === 'POST' => Http::response(['Ref_Key' => '6c14379e-c102-4674-8e97-51bdd22625a4'], 201),
                str_contains($url, 'Catalog_Контрагенты?') => Http::response(['value' => $this->supplierExists ? [['Ref_Key' => 'supplier-1', 'Description' => 'Ромашка']] : []]),
                str_contains($url, 'Catalog_Организации?') => Http::response(['value' => [['Ref_Key' => 'org-1', 'Description' => 'Наш']]]),
                str_contains($url, 'Catalog_Номенклатура?') => Http::response(['value' => [['Ref_Key' => 'item-1', 'Description' => 'Болт М8']]]),
                default => Http::response(['value' => []]),
            };
        });
    }

    private function upload(array $document = FakeAccountingBase::DOCUMENT): void
    {
        $this->fakeBase($document);
        $this->documentId = $this->post('/api/documents', [
            'integration_id' => Integration::query()->value('id'),
            'file' => FakeAccountingBase::file(),
        ], ['Accept' => 'application/json'])->assertAccepted()->assertJsonPath('data.counterparty.match', 'missing')->json('id');
    }

    public function test_missing_supplier_is_created_from_the_document_data(): void
    {
        $this->upload();

        $this->postJson("/api/documents/{$this->documentId}/counterparty")->assertOk();

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains(urldecode($request->url()), 'Catalog_Контрагенты')
            && $request->data() === [
                'Description' => 'ООО Ромашка',
                'НаименованиеПолное' => 'ООО Ромашка',
                'ИНН' => '7701234567',
                'ЮридическоеФизическоеЛицо' => 'ЮридическоеЛицо',
            ]);
    }

    public function test_sole_proprietor_is_created_without_a_kpp(): void
    {
        $this->upload(array_replace(FakeAccountingBase::DOCUMENT, [
            'counterparty' => ['name' => 'ИП Иванов И.И.', 'inn' => '500100732259', 'kpp' => '770701001'],
        ]));

        $this->postJson("/api/documents/{$this->documentId}/counterparty")->assertOk();

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains(urldecode($request->url()), 'Catalog_Контрагенты')
            && $request->data() === [
                'Description' => 'ИП Иванов И.И.',
                'НаименованиеПолное' => 'ИП Иванов И.И.',
                'ИНН' => '500100732259',
                'ЮридическоеФизическоеЛицо' => 'ИндивидуальныйПредприниматель',
            ]);
    }

    public function test_sole_proprietor_is_created_with_the_next_known_type_when_the_base_does_not_have_the_first(): void
    {
        $this->upload(array_replace(FakeAccountingBase::DOCUMENT, [
            'counterparty' => ['name' => 'ИП Иванов И.И.', 'inn' => '500100732259', 'kpp' => ''],
        ]));
        $this->unknownTypes = ['ИндивидуальныйПредприниматель'];

        $this->postJson("/api/documents/{$this->documentId}/counterparty")->assertOk();

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && ($request->data()['ЮридическоеФизическоеЛицо'] ?? null) === 'ФизическоеЛицо');
    }

    public function test_the_name_listed_by_the_base_is_used_for_a_sole_proprietor_without_a_failed_attempt(): void
    {
        $this->enumMembers = ['ФизическоеЛицо', 'ЮридическоеЛицо'];
        $this->upload(array_replace(FakeAccountingBase::DOCUMENT, [
            'counterparty' => ['name' => 'ИП Иванов И.И.', 'inn' => '500100732259', 'kpp' => ''],
        ]));

        $this->postJson("/api/documents/{$this->documentId}/counterparty")->assertOk();

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && ($request->data()['ЮридическоеФизическоеЛицо'] ?? null) === 'ФизическоеЛицо');
        Http::assertNotSent(fn (Request $request): bool => ($request->data()['ЮридическоеФизическоеЛицо'] ?? null) === 'ИндивидуальныйПредприниматель');
    }

    public function test_a_dedicated_entrepreneur_value_of_the_base_is_preferred(): void
    {
        $this->enumMembers = ['ФизическоеЛицо', 'ЮридическоеЛицо', 'ИндивидуальныйПредприниматель'];
        $this->upload(array_replace(FakeAccountingBase::DOCUMENT, [
            'counterparty' => ['name' => 'ИП Иванов И.И.', 'inn' => '500100732259', 'kpp' => ''],
        ]));

        $this->postJson("/api/documents/{$this->documentId}/counterparty")->assertOk();

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && ($request->data()['ЮридическоеФизическоеЛицо'] ?? null) === 'ИндивидуальныйПредприниматель');
    }

    public function test_the_reason_given_by_1c_reaches_the_user_when_it_rejects_the_supplier(): void
    {
        $this->upload();
        $this->rejection = ['odata.error' => ['code' => 'x', 'message' => ['lang' => 'ru', 'value' => 'Поле «КПП» не заполняется']]];

        $this->postJson("/api/documents/{$this->documentId}/counterparty")
            ->assertUnprocessable()
            ->assertJsonPath('message', '1С отклонила запись: Поле «КПП» не заполняется');
    }

    public function test_draft_becomes_ready_once_the_supplier_is_in_the_base(): void
    {
        $this->upload();
        $this->supplierExists = true;

        $this->postJson("/api/documents/{$this->documentId}/counterparty")
            ->assertOk()
            ->assertJsonPath('ready', true)
            ->assertJsonPath('data.counterparty.match', 'found');
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains(urldecode($request->url()), 'Catalog_Контрагенты'));
    }

    public function test_supplier_without_a_valid_inn_is_not_created(): void
    {
        $this->upload(array_replace(FakeAccountingBase::DOCUMENT, [
            'counterparty' => ['name' => 'ООО Ромашка', 'inn' => '123', 'kpp' => ''],
        ]));

        $this->postJson("/api/documents/{$this->documentId}/counterparty")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Чтобы создать контрагента, нужны название и ИНН из 10 или 12 цифр.');
    }
}
