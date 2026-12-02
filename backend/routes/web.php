<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Cabinet;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});
Route::view('/security', 'security')->name('security');

Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

    Route::middleware(['auth:web,company,employee', 'last.seen'])->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/change-password', [AuthController::class, 'changePassword']);

        Route::post('/email/verify', [EmailVerificationController::class, 'verify'])->middleware('throttle:10,1');
        Route::post('/email/resend', [EmailVerificationController::class, 'resend'])->middleware('throttle:3,1');
    });
});

Route::prefix('cabinet')->middleware(['auth:company,employee', 'last.seen', 'company.access'])->group(function () {
    Route::get('/dashboard', Cabinet\DashboardController::class);
    Route::get('/finance/rich-stone', Cabinet\RichStoneDashboardController::class)->middleware(['section:finance', 'throttle:30,1']);
    Route::get('/finance/sales/documents', Cabinet\FinanceSalesDocumentsController::class)->middleware('section:finance');
    Route::get('/finance/sales', Cabinet\FinanceSalesController::class)->middleware('section:finance');
    Route::get('/finance/sales/comparison', Cabinet\SalesComparisonController::class)->middleware('section:finance');
    Route::get('/finance/sales/orders', Cabinet\UnfOrderAnalyticsController::class)->middleware('section:finance');
    Route::get('/integrations/options', [Cabinet\IntegrationController::class, 'options']);
    Route::middleware('section:integrations')->group(function () {
        Route::get('/integrations', [Cabinet\IntegrationController::class, 'index']);
        Route::get('/integrations/{integration}/check', [Cabinet\IntegrationController::class, 'check'])->middleware('throttle:30,1');
    });
    Route::get('/statistics', Cabinet\StatisticsController::class)->middleware('section:analytics');
    Route::get('/subscription', Cabinet\SubscriptionController::class)->middleware('section:subscription');
    Route::get('/system-status', Cabinet\SystemStatusController::class)->middleware('section:system_status');
    Route::middleware('section:data_quality')->group(function () {
        Route::get('/data-quality/summary', [Cabinet\DataQualityController::class, 'summary']);
        Route::get('/data-quality/issues', [Cabinet\DataQualityController::class, 'issues']);
        Route::patch('/data-quality/counterparties/{counterparty}', [Cabinet\DataQualityController::class, 'updateCounterparty'])
            ->whereUuid('counterparty')
            ->middleware('throttle:30,1');
    });
    Route::middleware('company.access:owner')->group(function () {
        Route::get('/settings', [Cabinet\SettingsController::class, 'show']);
        Route::patch('/settings', [Cabinet\SettingsController::class, 'update']);

        Route::get('/employees', [Cabinet\EmployeeController::class, 'index']);
        Route::post('/employees', [Cabinet\EmployeeController::class, 'store']);
        Route::get('/employees/{employee}', [Cabinet\EmployeeController::class, 'show']);
        Route::get('/employees/{employee}/activity', Cabinet\EmployeeActivityController::class);
        Route::patch('/employees/{employee}', [Cabinet\EmployeeController::class, 'update']);
        Route::delete('/employees/{employee}', [Cabinet\EmployeeController::class, 'destroy']);
    });
});

Route::prefix('admin-panel')->middleware('admin')->group(function () {
    Route::get('/companies', [Admin\CompanyController::class, 'index']);
    Route::get('/companies/options', [Admin\CompanyController::class, 'options']);
    Route::post('/companies', [Admin\CompanyController::class, 'store']);
    Route::get('/companies/{company}', [Admin\CompanyController::class, 'show']);
    Route::patch('/companies/{company}', [Admin\CompanyController::class, 'update']);
    Route::delete('/companies/{company}', [Admin\CompanyController::class, 'destroy']);
    Route::post('/companies/{company}/reset-password', [Admin\CompanyController::class, 'resetPassword']);
    Route::get('/companies/{company}/employees', [Admin\CompanyEmployeeController::class, 'index']);

    Route::get('/statistics', Admin\StatisticsController::class);

    Route::get('/integrations', [Admin\IntegrationController::class, 'index']);
    Route::post('/integrations', [Admin\IntegrationController::class, 'store']);
    Route::patch('/integrations/{integration}', [Admin\IntegrationController::class, 'update']);
    Route::delete('/integrations/{integration}', [Admin\IntegrationController::class, 'destroy']);
    Route::get('/integrations/{integration}/test', [Admin\IntegrationController::class, 'testConnection']);

    Route::get('/users', [Admin\UserController::class, 'index']);
    Route::post('/users', [Admin\UserController::class, 'store']);
    Route::get('/users/{user}', [Admin\UserController::class, 'show']);
    Route::patch('/users/{user}', [Admin\UserController::class, 'update']);
    Route::delete('/users/{user}', [Admin\UserController::class, 'destroy']);
    Route::post('/users/{user}/reset-password', [Admin\UserController::class, 'resetPassword']);
});
