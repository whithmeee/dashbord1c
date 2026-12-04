<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

trait RespondsFromOneC
{
    private function respond(Request $request, callable $action, ?callable $present = null): Response
    {
        $integration = $request->user()->ownerCompany()->integrations()->findOrFail($request->integer('integration_id'));

        if (! $integration->is_active) {
            return response()->json(['message' => 'Выбранная база 1С отключена.', 'code' => 'integration_inactive'], 409);
        }

        try {
            $result = $action($integration);

            return $present === null ? response()->json($result) : $present($result);
        } catch (OneCRejectedException $exception) {
            return response()->json(['message' => $exception->publicMessage(), 'code' => 'onec_rejected'], 422);
        } catch (OneCException $exception) {
            return response()->json(['message' => $exception->publicMessage(), 'code' => 'onec_unavailable'], 502);
        }
    }
}
