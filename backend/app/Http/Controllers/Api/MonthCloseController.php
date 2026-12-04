<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\MonthCloseRequest;
use App\Services\MonthClose\MonthCloseBalances;
use App\Services\MonthClose\MonthCloseInvoices;
use App\Services\MonthClose\MonthCloseRules;
use App\Services\MonthClose\MonthCloseService;
use App\Services\MonthClose\MonthCloseSpreadsheet;
use App\Services\MonthClose\MonthCloseTurnover;
use Symfony\Component\HttpFoundation\Response;

class MonthCloseController extends Controller
{
    public function __construct(private readonly MonthCloseService $service) {}

    public function summary(MonthCloseRequest $request): Response
    {
        return $this->respond($request, fn ($integration): array => $this->service->summary(
            $integration,
            $request->string('month')->toString(),
            $request->boolean('refresh'),
        ));
    }

    public function details(MonthCloseRequest $request, string $check): Response
    {
        abort_unless($this->knownCheck($check), 404);

        return $this->respond($request, fn ($integration): array => $this->service->details(
            $integration,
            $request->string('month')->toString(),
            $check,
        ));
    }

    public function export(MonthCloseRequest $request, string $check): Response
    {
        abort_unless($this->knownCheck($check), 404);
        $month = $request->string('month')->toString();

        return $this->respond(
            $request,
            fn ($integration): string => $this->service->export($integration, $month, $check),
            fn (string $workbook): Response => response($workbook, 200, [
                'Content-Type' => MonthCloseSpreadsheet::CONTENT_TYPE,
                'Content-Disposition' => 'attachment; filename="month-close-'.$check.'-'.$month.'.xlsx"',
            ]),
        );
    }

    private function knownCheck(string $check): bool
    {
        return isset(MonthCloseRules::CHECKS[$check])
            || in_array($check, [MonthCloseTurnover::CHECK, MonthCloseInvoices::CHECK, MonthCloseBalances::ACCOUNTS_CHECK, MonthCloseBalances::STOCK_CHECK], true);
    }

    private function respond(MonthCloseRequest $request, callable $action, ?callable $present = null): Response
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
