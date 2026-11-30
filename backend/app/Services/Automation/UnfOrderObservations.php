<?php

namespace App\Services\Automation;

use App\Models\AutomationRule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class UnfOrderObservations
{
    public function preview(AutomationRule $rule, array $orders): array
    {
        $timestamps = $this->query($rule)->pluck('first_seen_at', 'order_key');
        $cutoff = CarbonImmutable::now()->subDays($rule->waiting_days);
        $matches = array_values(array_filter($orders, function (array $order) use ($timestamps, $cutoff): bool {
            $seen = $timestamps->get($order['counterparty_key']);

            return $seen !== null && CarbonImmutable::parse($seen, 'UTC')->lt($cutoff);
        }));

        return ['matches' => $matches, 'waiting' => count($orders) - count($matches), 'complete' => true];
    }

    public function record(AutomationRule $rule, array $orders): array
    {
        $keys = array_column($orders, 'counterparty_key');
        $this->query($rule)->whereNotIn('order_key', $keys)->delete();
        $now = CarbonImmutable::now();

        foreach (array_chunk($keys, 500) as $chunk) {
            $rows = array_map(fn (string $key): array => [
                'automation_rule_id' => $rule->id,
                'order_key' => $key,
                'first_seen_at' => $now,
            ], $chunk);
            DB::table('automation_order_observations')->insertOrIgnore($rows);
        }

        return $this->preview($rule, $orders);
    }

    public function clear(AutomationRule $rule): void
    {
        $this->query($rule)->delete();
    }

    private function query(AutomationRule $rule): Builder
    {
        return DB::table('automation_order_observations')->where('automation_rule_id', $rule->id);
    }
}
