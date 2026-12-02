<?php

namespace App\Services;

use Carbon\CarbonImmutable;

final class SupplierPaymentQuestion
{
    private const MONTHS = [
        'январ[ьяе]' => 1, 'феврал[ьяе]' => 2, 'март[ае]?' => 3, 'апрел[ьяе]' => 4, 'ма[йяе]' => 5, 'июн[ьея]' => 6,
        'июл[ьея]' => 7, 'август[ае]?' => 8, 'сентябр[ьяе]' => 9, 'октябр[ьяе]' => 10, 'ноябр[ьяе]' => 11, 'декабр[ьяе]' => 12,
    ];

    public function matches(string $question): bool
    {
        $question = mb_strtolower($question);
        if (! preg_match('/\b(?:поставщик\p{L}*|кредиторк\p{L}*|кредиторск\p{L}*)\b/u', $question)) {
            return false;
        }
        if (preg_match('/\b(?:оплатили|заплатили|перечислили|нужно\s+закупить|оплатить\s+сейчас\s+в\s+1с|нам\s+должн\p{L}*\s+поставщик\p{L}*|поставщик\p{L}*\s+должн\p{L}*\s+нам|поставщиков\s+перед\s+нами)\b/u', $question)) {
            return false;
        }

        return preg_match('/\b(?:должн\p{L}*|долг\p{L}*|задолженност\p{L}*|кредиторк\p{L}*|кредиторск\p{L}*|неоплачен\p{L}*|непогашен\p{L}*|не\s+оплачен\p{L}*|к\s+оплате|оплатить|заплатить|перечислить|погасить)\b/u', $question) === 1;
    }

    public function documentBreakdown(string $question): bool
    {
        return preg_match('/\b(?:по\s+(?:документ|сч[её]т|накладн)|(?:какие|неоплаченн\p{L}*|не\s+оплаченн\p{L}*)\s+(?:сч[её]т|накладн|документ))\p{L}*/iu', $question) === 1;
    }

    public function date(string $question, CarbonImmutable $today): ?CarbonImmutable
    {
        $question = mb_strtolower($question);
        if (preg_match('/\b(?:с\s+\d|от\s+\d|между|по\s+(?:организаци|договор|конкретн|контрагент)|на\s+(?:следующ|начало|ближайш)|ооо\b|ип\b|пао\b|ао\b|поставщику\b|срок\s+оплат|платёжн\p{L}*\s+календар|по\s+срокам|просроч|в\s+(?:рубл|доллар|евро))\p{L}*/u', $question)) {
            return null;
        }
        if (preg_match_all('/\b(\d{1,2})[.\/](\d{1,2})[.\/](20\d{2})\b/u', $question, $dates, PREG_SET_ORDER) > 0) {
            [, $day, $month, $year] = $dates[0];

            return count($dates) === 1 && checkdate((int) $month, (int) $day, (int) $year)
                ? $this->throughToday($today->setDate((int) $year, (int) $month, (int) $day), $today)
                : null;
        }
        if (preg_match('/\b(?:за|на\s+конец)\s+(?:прошл(?:ый|ого)|предыдущ(?:ий|его))\s+месяц(?:а)?\b/u', $question)) {
            return $today->subMonthNoOverflow()->endOfMonth()->startOfDay();
        }

        if (preg_match('/\bвчера\b/u', $question)) {
            return $today->subDay();
        }

        $months = implode('|', array_keys(self::MONTHS));
        if (preg_match_all('/\b(?:(\d{1,2})\s+)?('.$months.')\b(?:\s+(20\d{2}))?/u', $question, $matches, PREG_SET_ORDER) > 0) {
            if (count($matches) !== 1) {
                return null;
            }
            $defaultYear = str_contains($question, 'прошлого года') ? $today->year - 1 : $today->year;
            [, $day, $name, $year] = $matches[0] + [3 => $defaultYear];
            foreach (self::MONTHS as $prefix => $month) {
                if (preg_match('/^(?:'.$prefix.')$/u', $name)) {
                    if ($day !== '') {
                        return checkdate($month, (int) $day, (int) $year)
                            ? $this->throughToday($today->setDate((int) $year, $month, (int) $day), $today)
                            : null;
                    }
                    $date = $today->setDate((int) $year, $month, 1);

                    return $date->gt($today) ? null : $date->endOfMonth()->startOfDay()->min($today);
                }
            }
        }

        return preg_match('/\b(?:недел\p{L}*|квартал\p{L}*|год\p{L}*|вчера|завтра)\b|\d/u', $question) ? null : $today;
    }

    private function throughToday(CarbonImmutable $date, CarbonImmutable $today): ?CarbonImmutable
    {
        return $date->gt($today) ? null : $date;
    }
}
