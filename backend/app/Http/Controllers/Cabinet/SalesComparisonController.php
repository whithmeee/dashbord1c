<?php

namespace App\Http\Controllers\Cabinet;

use App\Exceptions\OneCException;
use App\Http\Controllers\Controller;
use App\Http\Requests\SalesComparisonRequest;
use App\Services\SalesComparison;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class SalesComparisonController extends Controller
{
    public function __invoke(SalesComparisonRequest $request, SalesComparison $comparison): JsonResponse
    {
        $integration = $request->user()->ownerCompany()->integrations()->findOrFail($request->integer('integration_id'));
        if (! $integration->is_active) {
            return response()->json([
                'message' => 'Выбранная база 1С отключена. Переключитесь на другую базу.',
                'code' => 'integration_inactive',
            ], 409);
        }

        $from = CarbonImmutable::createFromFormat('!Y-m-d', $request->string('from')->toString());
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $request->string('to')->toString());
        try {
            $currency = $request->string('currency_key')->toString();
            $report = $request->string('section')->toString() === 'products'
                ? $comparison->products($integration, $from, $to, $currency, $request->string('group_by')->toString() === 'product')
                : $comparison->report($integration, $from, $to, $currency);

            return response()->json($report);
        } catch (OneCException $exception) {
            return response()->json(['message' => $exception->publicMessage(), 'code' => 'onec_unavailable'], 502);
        }
    }
}
