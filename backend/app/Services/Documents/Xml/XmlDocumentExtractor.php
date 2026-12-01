<?php

namespace App\Services\Documents\Xml;

use App\Exceptions\DocumentException;
use Closure;
use DOMElement;

final class XmlDocumentExtractor
{
    public function __construct(
        private readonly XmlDocumentReader $reader,
        private readonly FnsDocument $fns,
        private readonly CommerceMlDocument $commerce,
    ) {}

    public function extract(string $xml, Closure $fallback): array
    {
        $tree = $this->reader->parse($xml);
        $root = $tree->documentElement;
        $documents = XmlFields::children($root, 'Документ', 'Document');
        if (count($documents) > 1) {
            throw new DocumentException('В XML несколько документов. Выгрузите каждый из них отдельным файлом.');
        }

        $document = $documents[0] ?? $root;
        $identifier = strtoupper(XmlFields::value($root, 'ИдФайл'));
        $label = XmlFields::value($document, 'ХозОперация', 'ВидДокумента', 'ТипДокумента', 'НаимДокОпр', 'НаименованиеДокумента', 'type', 'title');
        if (str_starts_with($identifier, 'ON_AKTSVERPOL_')) {
            throw new DocumentException('Это ответный титул акта сверки. Загрузите титул отправителя.');
        }
        if (str_starts_with($identifier, 'ON_AKTSVEROTP_') || XmlFields::child($document, 'СвДокКрАкт') !== null) {
            return (new ReconciliationXml)->extract($document);
        }
        $this->assertPrimary($root, $document, $identifier, $label);
        $raw = $this->fns->extract($document);
        if ($raw === null) {
            $form = $this->form($root, $document, $identifier, $label);
            $raw = match (true) {
                $form === 'stock_transfer' => StockTransferXml::extract($document),
                $root->localName === 'КоммерческаяИнформация' => $this->commerce->extract($document, $form),
                default => null,
            };
            if ($raw === null) {
                $this->removeSignatures($document);
                $text = $tree->saveXML($document) ?: '';
                if (mb_strlen($text) > 20000) {
                    throw new DocumentException('XML нестандартного формата слишком велик для разбора. Выгрузите документ в стандартном XML или PDF.');
                }
                $raw = $fallback("Вид документа: {$form}\n".$text);
                unset($raw['type'], $raw['counterparty']);
                $raw['form'] = $form;
            }
        }
        if (count((array) ($raw['items'] ?? [])) > 50) {
            throw new DocumentException('В XML больше 50 позиций. Раздел документов поддерживает до 50 позиций на документ.');
        }

        return $raw;
    }

    private function form(DOMElement $root, DOMElement $document, string $identifier, string $label): string
    {
        $byPrefix = match (true) {
            str_starts_with($identifier, 'DP_REZRUISP_'), str_starts_with($identifier, 'ON_AKTPR_') => 'act',
            str_starts_with($identifier, 'DP_TOVTORGPR_'), str_starts_with($identifier, 'ON_TOVTORGPR_') => 'torg12',
            str_starts_with($identifier, 'ON_NKORSCHFDOPPR_'), str_starts_with($identifier, 'ON_KORSCHFDOPPR_') => 'ukd',
            default => null,
        };

        return $byPrefix ?? XmlDocumentForm::fromLabel($label)
            ?? XmlDocumentForm::fromLabel($document->localName)
            ?? XmlDocumentForm::fromLabel(XmlFields::value($root, 'type', 'ВидДокумента'))
            ?? throw new DocumentException('Не удалось определить поддерживаемый вид документа в XML.');
    }

    private function assertPrimary(DOMElement $root, DOMElement $document, string $identifier, string $label): void
    {
        if ($root->localName === 'ContainerDescription') {
            throw new DocumentException('Это служебный файл пакета ЭДО. Загрузите основной XML документа.');
        }
        if (str_starts_with($identifier, 'ON_AKTSVER') || XmlFields::child($document, 'СвДокКрАкт') !== null
            || XmlFields::child(XmlFields::child($document, 'ТаблАкт'), 'ДогСв') !== null
            || preg_match('/акт.{0,8}свер|актсверки|reconciliation/iu', $label.' '.$document->localName) === 1) {
            throw new DocumentException('Загрузите титул отправителя акта сверки с периодом и таблицей расчётов.');
        }
        if (preg_match('/^(?:ON_(?:NSCHFDOP|N?KORSCHFDOP|AKT|TOVTORG)POK|DP_TOVTORGPOK|DP_REZRUZAK)_/', $identifier) === 1
            || XmlFields::child($document, 'ИдИнфПрод', 'ИдИнфОтпр') !== null) {
            throw new DocumentException('Это ответный титул ЭДО. Загрузите основной XML от продавца или исполнителя.');
        }
    }

    private function removeSignatures(DOMElement $element): void
    {
        foreach (XmlFields::children($element) as $child) {
            if (in_array($child->localName, ['ЭП', 'Подписант', 'Подписанты', 'Signature', 'Контакт', 'Контакты', 'БанкРекв', 'РасчетныеСчета', 'РасчетныйСчет'], true)) {
                $child->remove();
            } else {
                $this->removeSignatures($child);
            }
        }
    }
}
