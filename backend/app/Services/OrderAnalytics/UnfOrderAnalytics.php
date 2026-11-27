<?php

namespace App\Services\OrderAnalytics;

use App\Exceptions\OneCRejectedException;
use App\Models\Integration;
use App\Services\OneCClient;
use App\Services\OneCConfiguration;
use App\Services\OneCSchemaIndex;
use App\Services\SalesChanges;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

final class UnfOrderAnalytics
{
    public function __construct(
        private readonly OneCSchemaIndex $schemaIndex,
        private readonly UnfOrderData $data,
        private readonly UnfOrderInvoices $invoices,
        private readonly UnfOrderDeductions $deductions,
    ) {}

    public function report(Integration $integration, CarbonImmutable $from, CarbonImmutable $to, string $currency, int $offset = 0, string $brand = ''): array
    {
        $client = new OneCClient($integration);
        $schema = $this->schemaIndex->load($client);
        if (! $this->supports($schema)) {
            return ['status' => 'unsupported'];
        }

        $manufacturer = $this->manufacturer($client, $schema, $brand);
        $key = $client->cacheKey("unf-orders:v1:{$from->toDateString()}:{$to->toDateString()}:{$currency}:{$offset}:{$manufacturer}");

        $result = Cache::remember($key, 180, function () use ($client, $from, $to, $currency, $offset, $manufacturer): array {
            $orders = $this->data->orders($client, $from, $to, $currency, $offset);

            return [
                'status' => 'available',
                'orders' => $orders === [] ? [] : $this->read($client, $from, $to, $currency, $orders, $manufacturer),
                'next_offset' => count($orders) === UnfOrderData::PAGE_SIZE ? $offset + UnfOrderData::PAGE_SIZE : null,
            ];
        });

        return $result + ['manufacturer_available' => $brand === '' ? null : $manufacturer !== null];
    }

    private function supports(array $schema): bool
    {
        return isset(
            $schema[UnfOrderData::ORDERS]['СтруктурнаяЕдиницаПродажи_Key'],
            $schema[UnfOrderData::ORDERS]['Ответственный_Key'],
            $schema[UnfOrderData::ORDERS]['СостояниеЗаказа'],
            $schema[UnfOrderData::STATUSES],
            $schema[UnfOrderData::DEPARTMENTS],
            $schema[UnfOrderData::MANAGERS],
            $schema[OneCConfiguration::UNF_SALE.'_Запасы']['ЗаказПокупателя_Key'],
        );
    }

    private function manufacturer(OneCClient $client, array $schema, string $brand): ?string
    {
        if ($brand === '' || ! isset($schema[UnfOrderData::PRODUCTS]['Производитель_Key'], $schema['Catalog_Контрагенты'])) {
            return null;
        }

        $key = $client->cacheKey('manufacturer:'.hash('sha256', $brand));
        $reference = Cache::remember($key, 180, fn (): string|false => $this->data->manufacturer($client, $brand) ?? false);

        return $reference === false ? null : $reference;
    }

    private function read(OneCClient $client, CarbonImmutable $from, CarbonImmutable $to, string $currency, array $orders, ?string $manufacturer): array
    {
        $statuses = $client->catalogNames(UnfOrderData::STATUSES);
        $departments = $client->catalogNames(UnfOrderData::DEPARTMENTS);
        $managers = $client->catalogNames(UnfOrderData::MANAGERS);
        [$sales, $quantities] = $this->invoices->sales($client, array_keys($orders), $currency, $manufacturer);
        $completed = [];
        foreach ($orders as $key => $order) {
            if ($this->completed($order, $statuses) === true && array_key_exists($key, $sales)) {
                $completed[] = $key;
            }
        }

        try {
            $receipts = $this->invoices->receipts($client, $completed, $currency);
        } catch (OneCRejectedException $exception) {
            if (! in_array($exception->getCode(), [400, 404], true)) {
                throw $exception;
            }
            $receipts = null;
        }

        $expenses = $this->deductions->expenses($client, $completed, $from, $to, $currency);
        $commissions = $this->deductions->commission($client, $completed, $currency);
        $result = [];
        foreach ($orders as $key => $order) {
            $hasInvoice = array_key_exists($key, $sales);
            $closed = $this->completed($order, $statuses);
            $deduct = $closed === true && $hasInvoice;
            $receipt = $deduct ? $this->amount($receipts, $key) : null;
            $expense = $deduct ? $this->amount($expenses, $key) : null;
            $commission = $deduct ? $this->amount($commissions, $key) : null;
            $amount = (string) SalesChanges::amount($order['СуммаДокумента']);
            $department = $order['СтруктурнаяЕдиницаПродажи_Key'];
            $manager = $order['Ответственный_Key'];
            $result[] = [
                'key' => $key,
                'number' => $order['Number'],
                'date' => substr($order['Date'], 0, 10),
                'department_key' => $department,
                'department' => $client->resolveName($departments, $department),
                'manager_key' => $manager,
                'manager' => $client->resolveName($managers, $manager),
                'order_amount' => $amount,
                'sales_amount' => $this->amount($sales, $key),
                'receipt_amount' => $receipt,
                'period_expenses' => $expense,
                'commission' => $commission,
                'manufacturer_quantity' => $this->amount($quantities, $key),
                'shipment_profit_unavailable' => $deduct && in_array(null, [$receipt, $expense, $commission], true),
                ...($closed === null
                    ? ['expected_profit' => null, 'realized_profit' => null]
                    : UnfOrderProfit::calculate($closed, $hasInvoice, $amount, $receipt, $expense, $commission)),
            ];
        }

        return $result;
    }

    private function completed(array $order, array $statuses): ?bool
    {
        $key = $order['СостояниеЗаказа'];
        if ($key === '' || $key === UnfOrderData::EMPTY_KEY) {
            return false;
        }

        return isset($statuses[$key])
            ? str_replace('ё', 'е', mb_strtolower(trim($statuses[$key]))) === 'завершен'
            : null;
    }

    private function amount(?array $totals, string $key): ?string
    {
        return $totals === null ? null : (array_key_exists($key, $totals) ? $totals[$key] : '0.00');
    }
}
