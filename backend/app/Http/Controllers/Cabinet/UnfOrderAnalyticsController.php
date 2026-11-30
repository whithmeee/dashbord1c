<?php

namespace App\Http\Controllers\Cabinet;

use App\Exceptions\OneCException;
use App\Http\Controllers\Controller;
use App\Services\OrderAnalytics\UnfOrderAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class UnfOrderAnalyticsController extends Controller
{
    public function __invoke(Request $request, UnfOrderAnalytics $analytics): JsonResponse
    {
        $query = $request->validate([
            'integration_id' => ['required', 'integer'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'currency_key' => ['required', 'uuid'],
            'offset' => ['sometimes', 'integer', 'min:0'],
            'brand' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);
        $integration = $request->user()->ownerCompany()->integrations()->findOrFail($query['integration_id']);
        if (! $integration->is_active) {
            return response()->json(['code' => 'integration_inactive'], 409);
        }

        $from = CarbonImmutable::parse($query['from']);
        $to = CarbonImmutable::parse($query['to']);
        if ($to->greaterThanOrEqualTo($from->addYearNoOverflow())) {
            throw ValidationException::withMessages(['to' => 'Выберите период не больше года.']);
        }

        try {
            return response()->json($analytics->report(
                $integration, $from, $to, strtolower($query['currency_key']), $request->integer('offset'), trim($query['brand'] ?? ''),
            ));
        } catch (OneCException $exception) {
            return response()->json(['message' => $exception->publicMessage(), 'code' => 'onec_unavailable'], 502);
        }
    }
}
