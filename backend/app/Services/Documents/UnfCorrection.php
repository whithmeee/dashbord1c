<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Services\OneCClient;
use App\Services\OneCConfiguration;

final class UnfCorrection
{
    private const RECEIPT = 'Document_КорректировкаПоступления';

    private const SALE = 'Document_КорректировкаРеализации';

    private const TYPES = [
        'correction_receipt' => [self::RECEIPT, 'Запасы', [OneCConfiguration::UNF_RECEIPT => 'Запасы']],
        'correction_receipt_services' => [self::RECEIPT, 'Расходы', [OneCConfiguration::UNF_RECEIPT => 'Расходы']],
        'correction_sale' => [self::SALE, 'Запасы', [OneCConfiguration::UNF_SALE => 'Запасы']],
        'correction_sale_services' => [self::SALE, 'Запасы', [
            'Document_АктВыполненныхРабот' => 'РаботыИУслуги',
            OneCConfiguration::UNF_SALE => 'Запасы',
        ]],
    ];

    private const BASIS_OPERATIONS = [
        OneCConfiguration::UNF_RECEIPT => 'ПоступлениеОтПоставщика',
        OneCConfiguration::UNF_SALE => 'ПродажаПокупателю',
        'Document_АктВыполненныхРабот' => '',
    ];

    public function __construct(private readonly UnfDocumentVat $vat) {}

    public static function supports(string $type): bool
    {
        return isset(self::TYPES[$type]);
    }

    public static function entity(string $type, array $schema): ?string
    {
        [$entity, $part] = self::TYPES[$type];
        $fields = $schema[$entity] ?? [];
        $required = ['Date', 'Posted', 'Организация_Key', 'Контрагент_Key', 'ВидОперации', 'ДокументОснование',
            self::correctedDocumentField($entity), 'СуммаВключаетНДС', 'СуммаДокумента', 'НалогообложениеНДС'];

        return array_diff($required, array_keys($fields)) === []
            && ($fields[$part] ?? '') === 'Collection'
            && self::basisEntities($type, $schema) !== [] ? $entity : null;
    }

    public static function basisEntities(string $type, array $schema): array
    {
        [, , $sources] = self::TYPES[$type];
        $entities = [];
        foreach ($sources as $entity => $part) {
            $fields = $schema[$entity] ?? [];
            $operation = self::BASIS_OPERATIONS[$entity];
            $required = ['Ref_Key', 'Number', 'Date', 'Posted', 'DeletionMark', 'Организация_Key', 'Контрагент_Key', $part];
            if ($operation !== '') {
                $required[] = 'ВидОперации';
            }
            if (array_diff($required, array_keys($fields)) === []) {
                $entities[$entity] = $operation;
            }
        }

        return $entities;
    }

    public function payload(OneCClient $client, string $type, array $data, array $fields, array $refs): array
    {
        [$entity, $part, $sources] = self::TYPES[$type];
        $basisEntity = $data['base_document']['entity'] ?? '';
        $reference = $refs['basis'] ?? '';
        if (! isset($sources[$basisEntity]) || $reference === '') {
            throw new DocumentException('Сохраните черновик с найденным документом-основанием.');
        }

        $original = $client->fetchOne($basisEntity, ['$filter' => "Ref_Key eq guid'{$reference}' and Posted eq true and DeletionMark eq false"]);
        if ($original === null) {
            throw new DocumentException('Документ-основание не найден среди проведённых документов 1С.');
        }

        $sale = $entity === self::SALE;
        $goods = str_ends_with($type, '_services') === false;
        $rows = $this->rows($client, $data, $original[$sources[$basisEntity]] ?? [], $sale, $goods);
        $date = $data['date'].'T00:00:00';
        $values = [
            'Date' => $date,
            'Posted' => false,
            'Организация_Key' => $refs['buyer'],
            'Контрагент_Key' => $refs['counterparty'],
            'Договор_Key' => $original['Договор_Key'] ?? $refs['contract'] ?? null,
            'ВалютаДокумента_Key' => $original['ВалютаДокумента_Key'] ?? $data['contract']['currency_key'] ?? null,
            'ВидОперации' => 'СогласованноеИзменение',
            'СуммаВключаетНДС' => true,
            'НалогообложениеНДС' => $original['НалогообложениеНДС'] ?? (array_sum(array_column($rows, 'СуммаНДС')) > 0 ? 'ОблагаетсяНДС' : 'НеОблагаетсяНДС'),
            'НДСВключатьВСтоимость' => $original['НДСВключатьВСтоимость'] ?? null,
            'СтруктурнаяЕдиница_Key' => $original['СтруктурнаяЕдиница_Key'] ?? null,
            'Курс' => $original['Курс'] ?? null,
            'Кратность' => $original['Кратность'] ?? null,
            'СуммаДокумента' => round(array_sum(array_column($rows, 'Всего')), 2),
            'НомерВходящегоДокумента' => $sale ? null : $data['number'],
            'ДатаВходящегоДокумента' => $sale ? null : $date,
            'НомерИсходногоДокумента' => $data['base_document']['number'] ?: ($original['Number'] ?? null),
            'ДатаИсходногоДокумента' => $data['base_document']['date'] ? $data['base_document']['date'].'T00:00:00' : ($original['Date'] ?? null),
            'ОтражатьВУчете' => true,
            'ЭтоУниверсальныйДокумент' => true,
            'Комментарий' => "Создан ассистентом из файла (№ {$data['number']} от {$data['date']})",
        ];

        $corrected = self::correctedDocumentField($entity);
        $basisType = 'StandardODATA.'.$basisEntity;

        return array_filter($values, fn (mixed $value, string $field): bool => $value !== null && isset($fields[$field]), ARRAY_FILTER_USE_BOTH)
            + ['ДокументОснование' => $reference, 'ДокументОснование_Type' => $basisType, $corrected => $reference, $corrected.'_Type' => $basisType, $part => $rows];
    }

    private function rows(OneCClient $client, array $data, array $originals, bool $sale, bool $goods): array
    {
        $rows = [];
        foreach ($data['items'] as $index => $item) {
            $original = $this->takeOriginal($item, $originals);
            $vat = $this->vat->correctionLine($client, $item, $original, (float) $data['vat_total']);
            $before = [
                'Количество' => $item['before_quantity'],
                'Цена' => $item['before_price'],
                'Сумма' => $item['before_amount'],
                'СуммаНДС' => $original['СуммаНДС'] ?? 0,
                'Всего' => $item['before_amount'],
            ];
            $row = [
                'LineNumber' => (string) ($index + 1),
                'Номенклатура_Key' => $item['ref_key'],
                'Количество' => $item['quantity'],
                'Цена' => $item['price'],
                'Сумма' => $item['amount'],
                'Всего' => $item['amount'],
                'СтавкаНДС_Key' => $vat['key'],
                'СуммаНДС' => $vat['amount'],
                'СтавкаНДСДоИзменения_Key' => $original['СтавкаНДС_Key'] ?? null,
                'Содержание' => $item['name'],
                'СодержаниеДоИзменения' => $original['Содержание'] ?? $item['name'],
                'СтруктурнаяЕдиница_Key' => $original['СтруктурнаяЕдиница_Key'] ?? null,
            ];
            foreach ($before as $field => $value) {
                $row[$field.'ДоИзменения'] = $value;
                $row[$field.'ДоКорректировки'] = $value;
            }
            if ($sale) {
                $row['ТипНоменклатурыЗапас'] = $goods;
                $row['НомерСтрокиДокументаОснования'] = $original['LineNumber'] ?? null;
            }
            $rows[] = array_filter($row, fn (mixed $value): bool => $value !== null);
        }

        return $rows;
    }

    private function takeOriginal(array $item, array &$originals): array
    {
        $matches = array_filter($originals, fn (array $row): bool => ($row['Номенклатура_Key'] ?? null) === $item['ref_key']
            && abs((float) ($row['Количество'] ?? 0) - $item['before_quantity']) < 0.00001
            && abs((float) ($row['Всего'] ?? $row['Сумма'] ?? 0) - $item['before_amount']) < 0.011);
        if (count($matches) !== 1) {
            throw new DocumentException("Позиция «{$item['name']}» не совпадает однозначно со строкой документа-основания. Проверьте номенклатуру, количество и сумму до изменения.");
        }

        $index = array_key_first($matches);
        unset($originals[$index]);

        return $matches[$index];
    }

    private static function correctedDocumentField(string $entity): string
    {
        return $entity === self::SALE ? 'ИсправляемыйДокументРеализации' : 'ИсправляемыйДокументПоступления';
    }
}
