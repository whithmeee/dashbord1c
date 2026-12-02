<?php

namespace App\Services\RichStone;

use App\Models\Integration;
use App\Services\OneCClient;
use App\Services\OneCConfiguration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

class RichStoneDashboard
{
    public function __construct(private readonly ReturnDocuments $returns) {}

    public function snapshot(Integration $integration, string $organization, CarbonImmutable $month, bool $refresh): array
    {
        $key = $integration->onecCacheKey('rich-stone:v1:'.$organization.':'.$month->format('Y-m'));

        if (! $refresh && ($snapshot = Cache::get($key)) !== null) {
            return $snapshot;
        }

        $lock = $integration->onecCacheKey('rich-stone:read');

        return Cache::lock($lock, 20)->get(function () use ($key, $integration, $organization, $month, $refresh): array {
            if (! $refresh && ($snapshot = Cache::get($key)) !== null) {
                return $snapshot;
            }

            $snapshot = $this->read(new OneCClient($integration), $organization, $month);
            Cache::put($key, $snapshot, 120);

            return $snapshot;
        }) ?: abort(409, 'Отчёт уже обновляется. Повторите запрос позже.');
    }

    private function read(OneCClient $client, string $organization, CarbonImmutable $month): array
    {
        $incoming = OneCConfiguration::UNF_RECEIPT;
        $outgoing = OneCConfiguration::UNF_SALE;
        $customerReturns = $this->returns->read($client, $incoming, 'ВозвратОтПокупателя', $organization, $month);
        $supplierReturns = $this->returns->read($client, $outgoing, 'ВозвратПоставщику', $organization, $month);
        $verifiedReturns = count(array_filter([$customerReturns, $supplierReturns], fn (array $result): bool => in_array($result['status'], ['available', 'empty'], true)));
        $period = ['from' => $month->toDateString(), 'to' => $month->endOfMonth()->toDateString()];
        $fetchedAt = now()->toIso8601String();

        $cards = [
            ['losses', 'Потери', [
                $this->metric('losses.sales', 'Убыточные продажи', 'AccumulationRegister_Продажи/Turnovers', [
                    'reason' => 'Подтвердите валюту, себестоимость и порог маржи. Стоимость потерянных лидов также требует отдельного источника.',
                ]),
            ]],
            ['profit', 'Прибыль', [
                $this->metric('profit.net', 'Чистая прибыль', 'AccumulationRegister_ФинансовыйРезультат/Turnovers', [
                    'reason' => 'Подтвердите закрытие периода и сверьте финансовый результат с отчётом 1С.',
                ]),
                $this->metric('profit.plan', 'Выполнение плана', null, ['reason' => 'Укажите утверждённый источник плана продаж.']),
            ]],
            ['payments', 'Календарь оплат', [
                $this->metric('payments.due', 'К оплате и просрочено', null, ['reason' => 'Подтвердите сроки обязательств, валюту расчётов и учёт частичных оплат.']),
            ]],
            ['returns', 'Возвраты', [
                $this->metric('returns.customers', 'От покупателей', $incoming, $customerReturns),
                $this->metric('returns.suppliers', 'Поставщикам', $outgoing, $supplierReturns),
                $this->metric('returns.amount', 'Суммы возвратов', null, ['reason' => 'Подтвердите валюту документов, связи с исходными накладными и правила учёта НДС.']),
            ]],
            ['expenses', 'Расходы', [
                $this->metric('expenses.recognized', 'Признанные расходы', 'AccumulationRegister_ДоходыИРасходы', [
                    'reason' => 'Подтвердите статью, дату признания, валюту и распределение расходов по организациям.',
                ]),
            ]],
            ['products', 'Топ товаров', [
                $this->metric('products.sales', 'Рейтинг по продажам', 'AccumulationRegister_Продажи/Turnovers', [
                    'reason' => 'Подтвердите валюту регистра и правила учёта возвратов. Для рейтинга по прибыли также нужна сверка себестоимости.',
                ]),
            ]],
            ['employees', 'Сотрудники и рентабельность', [
                $this->metric('employees.profitability', 'Результаты по сотрудникам', 'Catalog_Сотрудники', [
                    'reason' => 'Подтвердите правила закрепления продаж и распределения начислений по сотрудникам.',
                ]),
            ]],
            ['offices', 'Рентабельность офисов', [
                $this->metric('offices.profitability', 'Результаты по офисам', 'Catalog_СтруктурныеЕдиницы', [
                    'reason' => 'Сопоставьте подразделения с офисами и подтвердите распределение доходов и затрат.',
                ]),
            ]],
            ['quality', 'Качество данных', [
                $this->metric('quality.sources', 'Прочитано источников возвратов', null, [
                    'status' => $verifiedReturns === 2 ? 'available' : 'partial',
                    'value' => $verifiedReturns,
                    'unit' => 'из 2',
                    'reason' => 'Счётчик успешных чтений двух направлений возвратов за выбранный месяц.',
                ]),
            ]],
        ];

        return [
            'organization' => $organization,
            'period' => $period,
            'fetchedAt' => $fetchedAt,
            'cards' => array_map(fn (array $card): array => [
                'id' => $card[0],
                'title' => $card[1],
                'metrics' => array_map(fn (array $metric): array => $metric + [
                    'period' => $period, 'fetchedAt' => $fetchedAt,
                ], $card[2]),
            ], $cards),
        ];
    }

    private function metric(string $id, string $label, ?string $source, array $result): array
    {
        return [
            'metricId' => $id,
            'version' => 1,
            'label' => $label,
            'source' => $source,
            'currency' => null,
            'completeness' => match ($result['status'] ?? null) {
                'available', 'empty' => 'complete',
                'partial' => 'partial',
                default => 'unknown',
            },
        ] + $result + ['value' => null, 'unit' => null, 'status' => 'unavailable', 'reason' => null, 'rows' => []];
    }
}
