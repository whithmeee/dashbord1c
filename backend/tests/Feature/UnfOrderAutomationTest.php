<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UnfOrderAutomationTest extends TestCase
{
    use RefreshDatabase;

    private const STATUS = '76b88ace-ea4e-4e6c-b5fe-568d56d5700c';

    private const ORDER = '70fb1629-f964-48db-a8a9-44d95890a48b';

    private const ASSIGNED_ORDER = '174b1fd4-38db-41b8-a960-f80388e1db3a';

    private const MANAGER = '694b2a7c-ec80-4dd8-a134-ff5425abf80f';

    private const INVOICE = 'da795e42-62ab-4e37-b8b9-f73df87ed926';

    private bool $hasInvoice = false;

    public function test_order_waits_two_days_from_first_observation_then_assigns_the_owner_even_with_employees(): void
    {
        $this->travelTo(now()->parse('2026-11-01 06:00:00 UTC'));
        $company = Company::factory()->create();
        $employee = Employee::factory()->for($company)->create(['sections' => ['automation']]);
        $integration = Integration::factory()->for($company)->create([
            'odata_url' => 'https://base.test/demo/odata/standard.odata',
        ]);
        $this->actingAs($company, 'company');
        Http::fake(fn (Request $request) => $this->oneC($request));

        $this->getJson('/api/automation/integrations/'.$integration->id.'/order-statuses')
            ->assertOk()->assertExactJson([['id' => self::STATUS, 'name' => 'Ждёт бухгалтера']]);
        $this->getJson('/api/automation/integrations/'.$integration->id.'/order-managers')
            ->assertOk()->assertExactJson([['id' => self::MANAGER, 'name' => 'Менеджер 1С']]);
        $id = $this->postJson('/api/automation/rules', [
            'kind' => 'unf_orders', 'integration_id' => $integration->id, 'employee_id' => null,
            'order_status_key' => self::STATUS, 'waiting_days' => 2,
            'order_assignees' => [['manager_key' => self::MANAGER, 'employee_id' => $employee->id]],
            'time' => '09:00', 'weekdays' => false, 'timezone' => 'Asia/Omsk',
        ])->assertCreated()->assertJsonPath('assign_to_owner', true)->json('id');
        $rule = "/api/automation/rules/{$id}";
        $this->postJson($rule.'/preview')->assertOk()->assertJsonPath('total', 0)->assertJsonPath('waiting', 2);
        $this->assertDatabaseCount('automation_order_observations', 0);
        $this->patchJson($rule, ['enabled' => true])->assertOk();
        $this->runRule($rule);
        $this->assertDatabaseCount('automation_order_observations', 2);
        $this->getJson('/api/automation?kind=unf_orders')->assertOk()->assertJsonPath('runs.0.waiting', 2);
        $this->assertDatabaseCount('automation_tasks', 0);

        $this->travel(2)->days();
        $this->runRule($rule);
        $this->assertDatabaseCount('automation_tasks', 0);
        $this->travel(1)->minute();
        $this->runRule($rule);
        $this->getJson('/api/automation?kind=unf_orders')->assertOk()
            ->assertJsonPath('rules.0.order_status_name', 'Ждёт бухгалтера')
            ->assertJsonCount(2, 'tasks.data')
            ->assertJsonPath('tasks.data.0.assigned_employee_id', null)
            ->assertJsonPath('tasks.data.0.counterparty', 'Заказ УНФ-10')
            ->assertJsonPath('tasks.data.0.open_url', 'https://base.test/demo/#e1cib/data/Document.ЗаказПокупателя?ref=a8a944d95890a48b48dbf96470fb1629');

        $this->app['auth']->forgetGuards();
        $this->actingAs($employee, 'employee');
        $this->getJson('/api/automation?kind=unf_orders')->assertOk()
            ->assertJsonCount(1, 'tasks.data')
            ->assertJsonPath('tasks.data.0.counterparty', 'Заказ УНФ-11')
            ->assertJsonPath('tasks.data.0.assigned_employee_id', $employee->id);

        $this->app['auth']->forgetGuards();
        $this->actingAs($company, 'company');
        $this->hasInvoice = true;
        $this->travel(1)->minute();
        $this->runRule($rule);
        $this->getJson('/api/automation?kind=unf_orders')->assertOk()
            ->assertJsonCount(0, 'tasks.data')->assertJsonPath('runs.0.closed_tasks', 2);
        $this->assertDatabaseCount('automation_order_observations', 0);
    }

    private function runRule(string $rule): void
    {
        $this->postJson($rule.'/run')->assertAccepted();
        $this->artisan('queue:work database --queue=automations --once')->assertSuccessful();
    }

    private function oneC(Request $request)
    {
        $entity = rawurldecode(basename(parse_url($request->url(), PHP_URL_PATH)));
        if ($entity === '$metadata') {
            return Http::response($this->metadata());
        }

        $rows = match ($entity) {
            'Catalog_СостоянияЗаказовПокупателей' => [['Ref_Key' => self::STATUS, 'Description' => 'Ждёт бухгалтера']],
            'Catalog_Сотрудники' => [['Ref_Key' => self::MANAGER, 'Description' => 'Менеджер 1С']],
            'Document_ЗаказПокупателя' => str_contains(rawurldecode($request->url()), "СостояниеЗаказа eq guid'".self::STATUS."'")
                ? [
                    ['Ref_Key' => self::ORDER, 'Number' => 'УНФ-10', 'СостояниеЗаказа' => self::STATUS, 'Ответственный_Key' => '00000000-0000-0000-0000-000000000000'],
                    ['Ref_Key' => self::ASSIGNED_ORDER, 'Number' => 'УНФ-11', 'СостояниеЗаказа' => self::STATUS, 'Ответственный_Key' => self::MANAGER],
                ]
                : null,
            'Document_РасходнаяНакладная_Запасы' => $this->hasInvoice
                ? [
                    ['Ref_Key' => self::INVOICE, 'ЗаказПокупателя_Key' => self::ORDER],
                    ['Ref_Key' => self::INVOICE, 'ЗаказПокупателя_Key' => self::ASSIGNED_ORDER],
                ]
                : [],
            'Document_РасходнаяНакладная' => $this->hasInvoice ? [['Ref_Key' => self::INVOICE]] : [],
            default => null,
        };

        return $rows === null ? Http::response([], 400) : Http::response(['value' => $rows]);
    }

    private function metadata(): string
    {
        $entities = [
            'Document_ЗаказПокупателя' => ['Ref_Key', 'Number', 'DeletionMark', 'ВидОперации', 'СостояниеЗаказа', 'Ответственный_Key'],
            'Catalog_СостоянияЗаказовПокупателей' => ['Ref_Key', 'Description'],
            'Catalog_Сотрудники' => ['Ref_Key', 'Description'],
            'Document_РасходнаяНакладная' => ['Ref_Key', 'DeletionMark', 'ВидОперации'],
            'Document_РасходнаяНакладная_Запасы' => ['Ref_Key', 'LineNumber', 'ЗаказПокупателя_Key'],
        ];
        $types = $sets = '';
        foreach ($entities as $entity => $fields) {
            $properties = implode('', array_map(
                fn (string $field): string => '<Property Name="'.$field.'" Type="'.($field === 'СостояниеЗаказа' ? 'Edm.Guid' : 'Edm.String').'"/>',
                $fields,
            ));
            $types .= "<EntityType Name=\"{$entity}\">{$properties}</EntityType>";
            $sets .= "<EntitySet Name=\"{$entity}\" EntityType=\"StandardODATA.{$entity}\"/>";
        }

        return "<Schema>{$types}<EntityContainer>{$sets}</EntityContainer></Schema>";
    }
}
