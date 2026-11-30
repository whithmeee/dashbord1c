<?php

namespace App\Services\Automation;

use Carbon\CarbonImmutable;

final class AutomationBusinessDays
{
    public static function before(CarbonImmutable $date, int $days): CarbonImmutable
    {
        while ($days > 0) {
            $date = $date->subDay();
            if ($date->isWeekday()) {
                $days--;
            }
        }

        return $date;
    }

    public static function reviewCutoff(CarbonImmutable $now): CarbonImmutable
    {
        $workingTime = $now->isWeekend() ? self::before($now, 1)->endOfDay() : $now;

        return self::before($workingTime, 1);
    }
}
