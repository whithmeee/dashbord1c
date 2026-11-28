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
        'correction_receipt_mixed' => [self::RECEIPT, 'Запасы', [OneCConfiguration::UNF_RECEIPT => 'Запасы']],
        'correction_sale' => [self::SALE, 'Запасы', [OneCConfiguration::UNF_SALE => 'Запасы']],
        'correction_sale_mixed' => [self::SALE, 'Запасы', [OneCConfiguration::UNF_SALE => 'Запасы']],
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

    public function __construct(private readonly UnfCorrectionRows $rows) {}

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

        if ($type === 'correction_receipt_mixed' && ($fields['Расходы'] ?? '') !== 'Collection') {
            return null;
        }
        if ($type === 'correction_sale_mixed' && ! isset($schema[$entity.'_Запасы']['ТипНоменклатурыЗапас'])) {
            return null;
        }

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
            $mixedBasis = match ($type) {
                'correction_receipt_mixed' => ($schema[$entity]['Расходы'] ?? '') === 'Collection',
                'correction_sale_mixed' => isset($schema[$entity.'_Запасы']['ТипНоменклатурыЗапас']),
                default => true,
            };
            if ($mixedBasis && array_diff($required, array_keys($fields)) === []) {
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
        $parts = $this->rows->build($client, $type, $part, $original, $sources[$basisEntity], $data, $sale);
        $rows = array_merge(...array_values($parts));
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
            + ['ДокументОснование' => $reference, 'ДокументОснование_Type' => $basisType, $corrected => $reference, $corrected.'_Type' => $basisType]
            + $parts;
    }

    private static function correctedDocumentField(string $entity): string
    {
        return $entity === self::SALE ? 'ИсправляемыйДокументРеализации' : 'ИсправляемыйДокументПоступления';
    }
}
