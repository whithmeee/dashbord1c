<?php

namespace Tests\Unit;

use App\Services\CounterpartyNames;
use App\Services\DataQualityRules;
use PHPUnit\Framework\TestCase;

class SimilarNamesRulesTest extends TestCase
{
    private const CAPABILITIES = [
        'tax_details' => true,
        'inn_validation' => false,
        'kpp_validation' => false,
        'legal_type' => true,
        'contracts' => false,
    ];

    private function row(string $id, string $name, string $inn, string $kpp = '770701001', string $type = 'ЮридическоеЛицо'): array
    {
        return ['Ref_Key' => $id, 'Description' => $name, 'ИНН' => $inn, 'КПП' => $kpp, 'ЮридическоеФизическоеЛицо' => $type];
    }

    private function issues(array $rows): array
    {
        $issues = [];

        foreach ((new DataQualityRules)->inspect($rows, [], self::CAPABILITIES) as $issue) {
            $issues["{$issue->rule}:{$issue->objectId}"] = $issue;
        }

        return $issues;
    }

    public function test_names_that_differ_only_in_legal_form_and_quotes_with_different_inn_are_flagged_for_both(): void
    {
        $issues = $this->issues([
            $this->row('a', '«Крымдорстрой» ООО', '9102180486'),
            $this->row('b', 'ООО "КРЫМДОРСТРОЙ"', '9108001091'),
            $this->row('c', 'Совсем другая компания', '7707083893'),
        ]);

        $this->assertSame(['similar_name:a', 'similar_name:b'], array_keys($issues));
        $this->assertSame('info', $issues['similar_name:a']->severity);
        $this->assertSame('duplicates', $issues['similar_name:a']->category);
        $this->assertSame(
            'Название похоже на «ООО "КРЫМДОРСТРОЙ"» (ИНН 9108001091), а ИНН другой. Проверьте, не один ли это контрагент.',
            $issues['similar_name:a']->message,
        );
    }

    public function test_the_same_inn_is_a_branch_or_an_inn_duplicate_and_not_a_similar_name(): void
    {
        $issues = $this->issues([
            $this->row('a', 'Оникс-Континенталь ООО', '2352043095', '235201001'),
            $this->row('b', 'ОНИКС-КОНТИНЕНТАЛЬ ООО', '2352043095', '772501001'),
        ]);

        $this->assertSame([], $issues);
    }

    public function test_a_card_without_inn_is_compared_with_the_same_name_that_has_one(): void
    {
        $issues = $this->issues([
            $this->row('a', 'Форум ООО', '6317139531'),
            $this->row('b', 'ООО ФОРУМ', ''),
        ]);

        $this->assertContains('similar_name:a', array_keys($issues));
        $this->assertStringContainsString('ИНН не указан', $issues['similar_name:a']->message);
    }

    public function test_private_persons_with_the_same_name_are_not_compared(): void
    {
        $issues = $this->issues([
            $this->row('a', 'Иванов Иван Иванович', '', '', 'ФизическоеЛицо'),
            $this->row('b', 'Иванов Иван Иванович', '500100732259', '', 'ФизическоеЛицо'),
        ]);

        $this->assertArrayNotHasKey('similar_name:a', $issues);
        $this->assertArrayNotHasKey('similar_name:b', $issues);
    }

    public function test_a_missing_inn_of_a_private_person_is_only_informational(): void
    {
        $issues = $this->issues([$this->row('a', 'Иванов Иван Иванович', '', '', 'ФизическоеЛицо')]);

        $this->assertSame('info', $issues['missing_inn:a']->severity);
        $this->assertSame('Не указан ИНН: для физического лица он не обязателен.', $issues['missing_inn:a']->message);
    }

    public function test_a_missing_inn_stays_critical_for_entrepreneurs_and_legal_entities(): void
    {
        $issues = $this->issues([
            $this->row('a', 'ИНДИВИДУАЛЬНЫЙ ПРЕДПРИНИМАТЕЛЬ ВЛАСОВА ТАТЬЯНА СЕРГЕЕВНА', '', '', 'ФизическоеЛицо'),
            $this->row('b', 'БУРОВ ФЕДОР ОЛЕГОВИЧ ИП', '', '', 'ФизическоеЛицо'),
            $this->row('c', 'Ромашка ООО', ''),
        ]);

        $this->assertSame('critical', $issues['missing_inn:a']->severity);
        $this->assertSame('critical', $issues['missing_inn:b']->severity);
        $this->assertSame('critical', $issues['missing_inn:c']->severity);
    }

    public function test_names_are_normalised_without_legal_forms_quotes_case_and_word_order(): void
    {
        $this->assertSame(
            CounterpartyNames::normalize('Общество с ограниченной ответственностью «Ёлка-Сервис»'),
            CounterpartyNames::normalize('СЕРВИС ЕЛКА ООО'),
        );
    }
}
