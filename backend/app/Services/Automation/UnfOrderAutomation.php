<?php

namespace App\Services\Automation;

use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use App\Models\AutomationRule;
use App\Models\Employee;
use App\Models\Integration;
use App\Services\OneCClient;
use App\Services\OneCConfiguration;
use App\Services\OneCDocumentLink;
use App\Services\OneCSchemaIndex;
use App\Services\OrderAnalytics\UnfOrderData;
use App\Services\OrderAnalytics\UnfOrderInvoices;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UnfOrderAutomation
{
    public function __construct(
        private readonly OneCSchemaIndex $schemaIndex,
        private readonly UnfOrderInvoices $invoices,
        private readonly OneCDocumentLink $links,
    ) {}

    public function statuses(Integration $integration): array
    {
        [$client, $schema] = $this->source($integration);
        $rows = $client->fetchAll(UnfOrderData::STATUSES, [
            '$select' => 'Ref_Key,Description',
        ] + (isset($schema[UnfOrderData::STATUSES]['DeletionMark']) ? ['$filter' => 'DeletionMark eq false'] : []));

        return $this->options($rows);
    }

    public function managers(Integration $integration): array
    {
        [$client, $schema] = $this->source($integration);
        if (! isset($schema[UnfOrderData::ORDERS]['Ответственный_Key'], $schema[UnfOrderData::MANAGERS]['Ref_Key'], $schema[UnfOrderData::MANAGERS]['Description'])) {
            throw new OneCRejectedException('Эта база УНФ не публикует ответственных за заказы.');
        }

        $rows = $client->fetchAll(UnfOrderData::MANAGERS, [
            '$select' => 'Ref_Key,Description',
        ] + (isset($schema[UnfOrderData::MANAGERS]['DeletionMark']) ? ['$filter' => 'DeletionMark eq false'] : []));

        return $this->options($rows);
    }

    public function assignees(Integration $integration, array $mappings): array
    {
        if ($mappings === []) {
            return [];
        }

        $managers = array_column($this->managers($integration), 'name', 'id');
        $employees = $this->availableEmployees($integration, array_column($mappings, 'employee_id'));
        $assignees = [];
        foreach ($mappings as $mapping) {
            $manager = strtolower($mapping['manager_key']);
            $employee = (int) $mapping['employee_id'];
            if (! isset($managers[$manager], $employees[$employee])) {
                throw ValidationException::withMessages(['order_assignees' => 'Выберите ответственного из указанной базы и сотрудника с доступом к автоматизации.']);
            }
            $assignees[$manager] = $employee;
        }

        return $assignees;
    }

    public function scan(AutomationRule $rule): array
    {
        $integration = $rule->integration;
        [$client, $schema] = $this->source($integration);
        $status = $rule->order_status_key;
        $fields = $schema[UnfOrderData::ORDERS];
        $assignees = $rule->order_assignees ?? [];
        $assignByOrder = $assignees !== [] && isset($fields['Ответственный_Key']);
        $employees = $assignByOrder ? $this->availableEmployees($integration, array_values($assignees)) : [];
        $reference = $fields['СостояниеЗаказа'] === 'Guid' ? "guid'{$status}'" : "'{$status}'";
        $orders = $client->fetchAll(UnfOrderData::ORDERS, [
            '$select' => 'Ref_Key,Number,СостояниеЗаказа'.($assignByOrder ? ',Ответственный_Key' : ''),
            '$filter' => "DeletionMark eq false and ВидОперации eq 'ЗаказНаПродажу' and СостояниеЗаказа eq {$reference}",
        ]);
        foreach ($orders as $order) {
            if (! Str::isUuid($order['Ref_Key'] ?? '') || strtolower((string) ($order['СостояниеЗаказа'] ?? '')) !== $status) {
                throw new OneCException('1С вернула неполные данные заказов по выбранному статусу.');
            }
        }

        $withInvoice = $this->invoices->withSalesInvoice($client, $schema, array_column($orders, 'Ref_Key'));
        $waiting = array_filter($orders, fn (array $order): bool => ! isset($withInvoice[$order['Ref_Key']]));

        return [
            'complete' => true,
            'matches' => array_values(array_map(fn (array $order): array => [
                'counterparty_key' => $order['Ref_Key'],
                'counterparty' => 'Заказ '.$order['Number'],
                'details' => 'В выбранном статусе больше '.$rule->waiting_days.' дн. и без расходной накладной.',
                'age' => 0,
                'amount' => 0,
                'assigned_employee_id' => $this->assignedEmployee($order, $assignees, $employees),
                'open_url' => $this->links->document($integration, UnfOrderData::ORDERS, $order['Ref_Key']),
            ], $waiting)),
        ];
    }

    private function assignedEmployee(array $order, array $assignees, array $available): ?int
    {
        $employee = $assignees[strtolower((string) ($order['Ответственный_Key'] ?? ''))] ?? null;

        return is_int($employee) && isset($available[$employee]) ? $employee : null;
    }

    private function availableEmployees(Integration $integration, array $ids): array
    {
        return $integration->company->employees()->whereKey($ids)->get(['id', 'sections'])
            ->filter(fn (Employee $employee): bool => $employee->hasSection('automation'))
            ->pluck('id', 'id')->all();
    }

    private function options(array $rows): array
    {
        $options = [];
        foreach ($rows as $row) {
            if (Str::isUuid($row['Ref_Key'] ?? '') && $row['Ref_Key'] !== UnfOrderData::EMPTY_KEY) {
                $options[] = ['id' => strtolower($row['Ref_Key']), 'name' => $row['Description']];
            }
        }

        return $options;
    }

    private function source(Integration $integration): array
    {
        $client = new OneCClient($integration);
        $schema = $this->schemaIndex->load($client);
        $fields = $schema[UnfOrderData::ORDERS] ?? [];

        if (OneCConfiguration::detect($schema) !== OneCConfiguration::Unf
            || ! isset($fields['Ref_Key'], $fields['Number'], $fields['DeletionMark'], $fields['ВидОперации'], $fields['СостояниеЗаказа'])
            || ! in_array($fields['СостояниеЗаказа'], ['Guid', 'String'], true)
            || ! isset($schema[UnfOrderData::STATUSES]['Ref_Key'], $schema[UnfOrderData::STATUSES]['Description'])
            || ! $this->invoices->supportsSalesLinks($schema)) {
            throw new OneCRejectedException('В публикации УНФ недоступны статусы заказов или связи с расходными накладными.');
        }

        return [$client, $schema];
    }
}
