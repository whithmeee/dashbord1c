<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Services\OneCConfiguration;

final class UnfTaxInvoice
{
    private const RECEIVED = 'factura_in';

    private const ISSUED = 'factura_out';

    private const INVOICES = [
        self::RECEIVED => ['Document_СчетФактураПолученный', 'Поступление'],
        self::ISSUED => ['Document_СчетФактура', 'Продажа'],
    ];

    public static function handles(string $type): bool
    {
        return isset(self::INVOICES[$type]);
    }

    public static function entity(string $type, array $schema): ?string
    {
        [$entity] = self::INVOICES[$type];
        $fields = $schema[$entity] ?? [];
        $required = ['Date', 'Posted', 'Организация_Key', 'Контрагент_Key', 'ВидОперации', 'ДокументОснование', 'ДокументыОснования'];
        if ($type === self::RECEIVED) {
            array_push($required, 'НомерВходящегоДокумента', 'ДатаВходящегоДокумента');
        }

        return array_diff($required, array_keys($fields)) === []
            && $fields['ДокументОснование'] === 'String'
            && $fields['ДокументыОснования'] === 'Collection'
            && self::basisEntities($type, $schema) !== [] ? $entity : null;
    }

    public static function basisEntities(string $type, array $schema): array
    {
        $entities = $type === self::RECEIVED
            ? [OneCConfiguration::UNF_RECEIPT => 'ПоступлениеОтПоставщика']
            : [OneCConfiguration::UNF_SALE => 'ПродажаПокупателю', 'Document_АктВыполненныхРабот' => ''];
        $required = ['Ref_Key', 'Number', 'Date', 'Posted', 'DeletionMark', 'Организация_Key', 'Контрагент_Key'];

        return array_filter($entities, function (string $operation, string $entity) use ($schema, $required): bool {
            $fields = array_keys($schema[$entity] ?? []);
            $required = $operation === '' ? $required : [...$required, 'ВидОперации'];

            return array_diff($required, $fields) === [];
        }, ARRAY_FILTER_USE_BOTH);
    }

    public static function payload(string $type, array $data, array $fields, array $refs): array
    {
        $basis = $data['base_document'] ?? [];
        if (empty($refs['basis']) || empty($basis['entity'])) {
            throw new DocumentException('Сохраните черновик с найденным документом-основанием.');
        }

        $date = $data['date'].'T00:00:00';
        $incoming = $type === self::RECEIVED;
        $link = ['ДокументОснование' => $refs['basis'], 'ДокументОснование_Type' => 'StandardODATA.'.$basis['entity']];
        $values = [
            'Date' => $date,
            'Posted' => false,
            'ВидОперации' => self::INVOICES[$type][1],
            'КодВидаОперации' => '01',
            'Организация_Key' => $refs['buyer'],
            'Контрагент_Key' => $refs['counterparty'],
            'Договор_Key' => $refs['contract'] ?? null,
            'ВалютаДокумента_Key' => $data['contract']['currency_key'] ?? null,
            'НомерВходящегоДокумента' => $incoming ? $data['number'] : null,
            'ДатаВходящегоДокумента' => $incoming ? $date : null,
            'ДатаВыставления' => $incoming ? null : $date,
            'СуммаДокумента' => $data['total'],
            'СуммаНДСДокумента' => $data['vat_total'] ?? null,
            'Комментарий' => "Создан ассистентом из файла (№ {$data['number']} от {$data['date']})",
        ];

        return array_filter($values, fn (mixed $value, string $field): bool => $value !== null && isset($fields[$field]), ARRAY_FILTER_USE_BOTH)
            + $link + ['ДокументыОснования' => [['LineNumber' => '1'] + $link]];
    }
}
