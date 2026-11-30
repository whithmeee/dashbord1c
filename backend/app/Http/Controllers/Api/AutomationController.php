<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateAutomationRuleRequest;
use App\Models\AutomationRule;
use App\Models\Employee;
use App\Services\Automation\AutomationScan;
use App\Services\Automation\AutomationScheduler;
use App\Services\Automation\AutomationWorkspace;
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
        $input = $request->validate(['kind' => ['sometimes', 'required', Rule::in(AutomationRule::KINDS)]]);

        return response()->json($this->workspace->view($request->user(), $input['kind'] ?? AutomationRule::RECEIVABLES));
    }

    public function store(CreateAutomationRuleRequest $request): JsonResponse
    {
        $company = $request->user();
        $company->integrations()->where('is_active', true)->findOrFail($request->integer('integration_id'));
        if ($request->filled('employee_id')) {
            $employee = $company->employees()->findOrFail($request->integer('employee_id'));
            if (! $employee->hasSection('automation')) {
                throw ValidationException::withMessages(['employee_id' => 'У сотрудника должен быть доступ к автоматизации.']);
            }
        }

        $rule = AutomationRule::query()->create($request->validated() + [
            'kind' => AutomationRule::RECEIVABLES,
            'minimum_amount' => 0,
            'age' => 0,
            'assign_to_owner' => ! $request->filled('employee_id'),
        ]);

        return response()->json($rule, 201);
    }

    public function preview(Request $request, int $rule, AutomationScan $scanner): JsonResponse
    {
        $rule = $this->workspace->rules($request->user())->findOrFail($rule);
        abort_if($rule->next_run_at !== null, 409, 'Приостановите правило перед пробным прогоном.');
        abort_unless($rule->eligible(), 409, 'Проверьте подключение к 1С и доступ ответственного к автоматизации.');

        try {
            $scan = $scanner->scan($rule);
        } catch (OneCRejectedException) {
            $message = match ($rule->kind) {
                AutomationRule::DATA_QUALITY => 'Для этой базы недоступна проверка ИНН контрагентов.',
                AutomationRule::RECEIVABLES => 'Для этой базы недоступен расчёт возраста долга.',
            };

            return response()->json(['message' => $message], 422);
        } catch (OneCException) {
            return response()->json(['message' => 'Не удалось выполнить проверку в 1С. Повторите попытку.'], 502);
        }

        AutomationRule::query()->whereKey($rule->id)->whereNull('next_run_at')->update(['previewed_at' => now()]);

        return response()->json([
            'total' => count($scan['matches']),
            'complete' => $scan['complete'],
            'items' => array_slice($scan['matches'], 0, 25),
        ]);
    }

    public function updateRule(Request $request, int $rule): JsonResponse
    {
        $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = $request->boolean('enabled');
        $updated = DB::transaction(function () use ($request, $rule, $enabled): AutomationRule {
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
            }

            $rule->save();

            return $rule;
        });

        return response()->json($updated);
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
        if ($account instanceof Employee) {
            $rules->where('employee_id', $account->id);
        }

        $task = $this->workspace->tasks($rules)->findOrFail($task);
        $task->completed = true;
        $task->save();

        return response()->noContent();
    }
}
