<?php

namespace App\Services;

final class CounterpartyNames
{
    private const LEGAL_FORM_WORDS = [
        'ооо', 'оао', 'зао', 'пао', 'ао', 'нко', 'ип',
        'общество', 'с', 'ограниченной', 'ответственностью', 'акционерное', 'публичное', 'закрытое', 'открытое',
        'индивидуальный', 'предприниматель',
    ];

    public static function normalize(string $name): string
    {
        $lower = str_replace('ё', 'е', mb_strtolower($name));
        $words = preg_split('/[^\p{L}\p{N}]+/u', $lower, -1, PREG_SPLIT_NO_EMPTY);
        $words = array_values(array_diff($words, self::LEGAL_FORM_WORDS));
        sort($words);

        return implode(' ', $words);
    }

    public static function isTaxOrSocialInsuranceAuthority(string $name): bool
    {
        $name = trim(preg_replace('/[\p{Z}\s]+/u', ' ', mb_strtolower($name)) ?? '');
        if (preg_match('/^(?:уфк|управление федерального казначейства|казначейство россии)(?= |\()[^(]*\(([^()]*)\)/u', $name, $recipient) === 1) {
            $name = trim($recipient[1]);
        }

        if (preg_match('/(?:^|[\s«»"])(?:ооо|оао|зао|пао|ао|ип)(?:$|[\s«»"])/u', $name) === 1) {
            return false;
        }

        return preg_match(
            '/^(?:(?:ми *фнс|ифнс|уфнс|фнс)(?=$| россии(?: |$)| по | *№| *[0-9])'
                .'|(?:межрегиональная инспекция|межрайонная инспекция|инспекция|управление) (?:федеральной налоговой службы|фнс)(?=$| )'
                .'|федеральная налоговая служба(?=$| )'
                .'|(?:осфр|сфр)(?=$| по | россии(?: |$))'
                .'|социальный фонд россии(?=$| )'
                .'|(?:отделение )?фонда? пенсионного и социального страхования российской федерации(?=$| ))/u',
            $name,
        ) === 1;
    }

    public static function isEntrepreneur(string $name): bool
    {
        return preg_match('/(^|[^\p{L}])(ип|индивидуальный\s+предприниматель)([^\p{L}]|$)/u', mb_strtolower($name)) === 1;
    }

    public static function isPrivatePerson(string $name, ?string $legalType): bool
    {
        return $legalType === 'person' && ! self::isEntrepreneur($name);
    }
}
