<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateAutomationRuleRequest;
use App\Models\AutomationRule;
use App\Services\Automation\AutomationScan;
use App\Services\Automation\AutomationScheduler;
use App\Services\Automation\AutomationWorkspace;
use App\Services\Automation\UnfOrderAutomation;
use App\Services\Automation\UnfOrderObservations;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AutomationController extends Controller
{
    public function __construct(private readonly AutomationWorkspace $workspace) {}

    public function index(Request $request): JsonResponse
    {
        $input = $request->validate(['kind' => ['sometimes', 'required', Rule::in(AutomationRule::SECTIONS)]]);

        return response()->json($this->workspace->view($request->user(), $input['kind'] ?? AutomationRule::RECEIVABLES));
    }

    public function store(CreateAutomationRuleRequest $request, UnfOrderAutomation $orders): JsonResponse
    {
        $company = $request->user();
        $input = $request->validated();
        $kind = $input['kind'] ?? AutomationRule::RECEIVABLES;
        $integration = $company->integrations()->where('is_active', true)->findOrFail($request->integer('integration_id'));
        if ($request->filled('employee_id')) {
            $employee = $company->employees()->findOrFail($request->integer('employee_id'));
            if (! AutomationRule::canAssign($kind, $employee)) {
                throw ValidationException::withMessages(['employee_id' => 'У сотрудника должен быть доступ к автоматизации и к разделу, связанному с правилом.']);
            }
        }

        if ($kind === AutomationRule::UNF_ORDERS) {
            try {
                $statuses = array_column($orders->statuses($integration), 'name', 'id');
                $input['order_assignees'] = $orders->assignees($integration, $input['order_assignees'] ?? []);
            } catch (OneCRejectedException $exception) {
                return response()->json(['message' => $exception->publicMessage()], 422);
            } catch (OneCException) {
                return response()->json(['message' => OneCException::CONNECTION_MESSAGE], 502);
            }

            $key = strtolower($input['order_status_key']);
            if (! isset($statuses[$key])) {
                throw ValidationException::withMessages(['order_status_key' => 'Выберите статус из указанной базы 1С.']);
            }

            $input['order_status_key'] = $key;
            $input['order_status_name'] = $statuses[$key];
        }

        $rule = AutomationRule::query()->create($input + [
            'kind' => AutomationRule::RECEIVABLES,
            'minimum_amount' => 0,
            'age' => 0,
            'assign_to_owner' => ! $request->filled('employee_id'),
        ]);

        return response()->json($rule, 201);
    }

    public function preview(Request $request, int $rule, AutomationScan $scanner, UnfOrderObservations $observations): JsonResponse
    {
        $rule = $this->workspace->rules($request->user())->findOrFail($rule);
        abort_if($rule->next_run_at !== null, 409, 'Приостановите правило перед пробным прогоном.');
        abort_unless($rule->eligible(), 409, 'Проверьте подключение к 1С и доступ ответственного к автоматизации.');

        try {
            $scan = $scanner->scan($rule, preview: true);
        } catch (OneCRejectedException) {
            $message = match ($rule->kind) {
                AutomationRule::DATA_QUALITY => 'Для этой базы недоступна проверка ИНН контрагентов.',
                AutomationRule::DUPLICATE_COUNTERPARTIES => 'Для этой базы недоступна проверка дублей по ИНН и КПП.',
                AutomationRule::RECEIVABLES => 'Для этой базы недоступен расчёт возраста долга.',
                AutomationRule::UNPAID => 'Для этой базы недоступна проверка погашений.',
                AutomationRule::UNF_ORDERS => 'Для этой базы недоступна проверка заказов и накладных УНФ.',
                AutomationRule::MONTH_CLOSE => 'Публикация 1С не содержит данных для проверки закрытия месяца.',
                AutomationRule::DOCUMENTS => 'Не удалось проверить черновики документов.',
                AutomationRule::DUPLICATE_DOCUMENTS => 'Не удалось проверить возможные дубли документов.',
            };

            return response()->json(['message' => $message], 422);
        } catch (OneCException) {
            return response()->json(['message' => OneCException::CONNECTION_MESSAGE], 502);
        }

        AutomationRule::query()->whereKey($rule->id)->whereNull('next_run_at')->update(['previewed_at' => now()]);

        if ($rule->kind === AutomationRule::UNF_ORDERS) {
            $scan = $observations->preview($rule, $scan['matches']);
        }

        return response()->json([
            'total' => count($scan['matches']),
            'complete' => $scan['complete'],
            'items' => array_slice($scan['matches'], 0, 25),
            ...array_intersect_key($scan, ['waiting' => true, 'starts_on' => true, 'closing_on' => true]),
        ]);
    }

    public function updateRule(Request $request, int $rule, UnfOrderObservations $observations): JsonResponse
    {
        $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = $request->boolean('enabled');
        $updated = DB::transaction(function () use ($request, $rule, $enabled, $observations): AutomationRule {
            $rule = $this->workspace->rules($request->user())->lockForUpdate()->findOrFail($rule);

            if ($enabled && $rule->next_run_at === null) {
                if ($rule->previewed_at === null || ! $rule->eligible()) {
                    throw ValidationException::withMessages(['enabled' => 'Сначала выполните пробный прогон.']);
                }
                $rule->next_run_at = $rule->nextAfter(CarbonImmutable::now());
            }

            if (! $enabled) {
                $rule->next_run_at = null;
                $rule->previewed_at = null;
                if ($rule->kind === AutomationRule::UNF_ORDERS) {
                    $observations->clear($rule);
                }
            }

            $rule->save();

            return $rule;
        });

        return response()->json($updated);
    }

    public function orderStatuses(Request $request, int $integration, UnfOrderAutomation $orders): JsonResponse
    {
        return $this->orderOptions($request, $integration, $orders->statuses(...));
    }

    public function orderManagers(Request $request, int $integration, UnfOrderAutomation $orders): JsonResponse
    {
        return $this->orderOptions($request, $integration, $orders->managers(...));
    }

    private function orderOptions(Request $request, int $integration, callable $load): JsonResponse
    {
        $integration = $request->user()->integrations()->where('is_active', true)->findOrFail($integration);

        try {
            return response()->json($load($integration));
        } catch (OneCRejectedException $exception) {
            return response()->json(['message' => $exception->publicMessage()], 422);
        } catch (OneCException) {
            return response()->json(['message' => OneCException::CONNECTION_MESSAGE], 502);
        }
    }

    public function run(Request $request, int $rule, AutomationScheduler $scheduler): JsonResponse
    {
        $rule = $this->workspace->rules($request->user())->findOrFail($rule);
        $run = $scheduler->dispatchNow($rule);
        abort_if($run === null, 409, 'Включите правило и проверьте подключение к 1С и доступ ответственного.');

        return response()->json($run, 202);
    }

    public function updateTask(Request $request, int $task): Response
    {
        $request->validate(['completed' => ['required', 'accepted']]);
        $account = $request->user();
        $rules = $this->workspace->rules($account->ownerCompany());
        $task = $this->workspace->visibleTasks($account, $rules)->findOrFail($task);
        $task->completed = true;
        $task->save();

        return response()->noContent();
    }
}
