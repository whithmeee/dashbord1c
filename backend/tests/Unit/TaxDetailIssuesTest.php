<?php

namespace Tests\Unit;

use App\Services\DataQualityRules;
use PHPUnit\Framework\TestCase;

class TaxDetailIssuesTest extends TestCase
{
    private function capabilities(bool $flags = true): array
    {
        return [
            'tax_details' => true,
            'inn_validation' => $flags,
            'kpp_validation' => $flags,
            'legal_type' => true,
            'contracts' => false,
        ];
    }

    private function card(array $values): array
    {
        return $values + [
            'Ref_Key' => 'c1',
            'Description' => 'МЭК ООО',
            'ИНН' => '1326191680',
            'КПП' => '132701001',
            'ЮридическоеФизическоеЛицо' => 'ЮридическоеЛицо',
            'ИННВведенКорректно' => true,
            'КППВведенКорректно' => true,
        ];
    }

    private function found(array $row, bool $flags = true): array
    {
        $found = [];

        foreach ((new DataQualityRules)->inspect([$row], [], $this->capabilities($flags)) as $issue) {
            $found[$issue->rule] = $issue->severity;
        }

        return $found;
    }

    public function test_a_correct_inn_and_kpp_that_1c_left_unconfirmed_are_only_information(): void
    {
        $found = $this->found($this->card(['ИННВведенКорректно' => false, 'КППВведенКорректно' => false]));

        $this->assertSame(['unconfirmed_inn' => 'info', 'unconfirmed_kpp' => 'info'], $found);
    }

    public function test_a_wrong_inn_is_critical_by_its_own_check_even_without_the_1c_flag(): void
    {
        $this->assertSame(['invalid_inn' => 'critical'], $this->found($this->card(['ИНН' => '1326191681']), flags: false));
        $this->assertSame(['invalid_inn' => 'critical'], $this->found($this->card(['ИНН' => '000000000000']), flags: false));
        $this->assertSame(['invalid_inn' => 'critical'], $this->found($this->card(['ИНН' => '132619168', 'ИННВведенКорректно' => false])));
    }

    public function test_a_wrong_kpp_is_a_warning_by_its_own_check(): void
    {
        $this->assertSame(['invalid_kpp' => 'warning'], $this->found($this->card(['КПП' => '13270100']), flags: false));
    }

    public function test_when_1c_confirms_the_number_its_own_verdict_is_trusted(): void
    {
        $this->assertSame([], $this->found($this->card(['ИНН' => '1326191681', 'ИННВведенКорректно' => true])));
    }

    public function test_foreign_counterparties_are_not_checked_against_russian_number_formats(): void
    {
        $found = $this->found($this->card([
            'ЮридическоеФизическоеЛицо' => 'ЮридическоеЛицоНерезидент',
            'ИНН' => 'DE123456789',
            'КПП' => 'X1',
            'ИННВведенКорректно' => false,
            'КППВведенКорректно' => false,
        ]));

        $this->assertSame([], $found);
    }

    public function test_a_valid_card_has_no_tax_issues(): void
    {
        $this->assertSame([], $this->found($this->card([])));
    }
}
