<?php

use App\Http\Controllers\Api\AutomationController;
use App\Http\Controllers\Api\BankStatementController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\DocumentDraftController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\MessageStreamController;
use App\Http\Controllers\Api\MonthCloseController;
use App\Http\Controllers\Api\PayablesController;
use App\Http\Controllers\Api\ReceivablesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'last.seen', 'company.access:subscription', 'section:chat'])->group(function () {
    Route::get('/chats', [ChatController::class, 'index']);
    Route::post('/chats', [ChatController::class, 'store']);
    Route::patch('/chats/{chat}', [ChatController::class, 'update']);
    Route::delete('/chats/{chat}', [ChatController::class, 'destroy']);

    Route::get('/chats/{chat}/messages/{message}/export', [MessageController::class, 'export'])->whereNumber('message')->middleware('throttle:20,1');
    Route::get('/chats/{chat}/messages', [MessageController::class, 'index']);
    Route::post('/chats/{chat}/messages', [MessageController::class, 'store'])->middleware('throttle:20,1');
    Route::post('/chats/{chat}/messages/stream', MessageStreamController::class)->middleware('throttle:20,1');
    Route::get('/chats/{chat}/message-requests/{requestId}', [MessageController::class, 'status']);

});

Route::middleware(['auth:sanctum', 'last.seen', 'company.access:subscription', 'section:documents'])->group(function () {
    Route::post('/bank-statements/preview', [BankStatementController::class, 'preview'])->middleware('throttle:10,1');
    Route::post('/bank-statements/{preview}/write', [BankStatementController::class, 'write'])->whereUuid('preview')->middleware('throttle:120,1');
    Route::get('/documents', [DocumentDraftController::class, 'index']);
    Route::post('/documents', [DocumentDraftController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/documents/{document}', [DocumentDraftController::class, 'show']);
    Route::patch('/documents/{document}', [DocumentDraftController::class, 'update']);
    Route::post('/documents/{document}/retry', [DocumentDraftController::class, 'retry'])->middleware('throttle:10,1');
    Route::get('/documents/{document}/nomenclature-options', [DocumentDraftController::class, 'nomenclatureOptions']);
    Route::post('/documents/{document}/nomenclature', [DocumentDraftController::class, 'createNomenclature'])->middleware('throttle:10,1');
    Route::post('/documents/{document}/counterparty', [DocumentDraftController::class, 'createCounterparty'])->middleware('throttle:10,1');
    Route::post('/documents/{document}/contract', [DocumentDraftController::class, 'createContract'])->middleware('throttle:10,1');
    Route::post('/documents/{document}/write', [DocumentDraftController::class, 'write'])->middleware('throttle:10,1');
    Route::post('/documents/{document}/write-review', [DocumentDraftController::class, 'reconcileWrite'])->middleware('throttle:10,1');
    Route::delete('/documents/{document}', [DocumentDraftController::class, 'destroy']);

});

Route::middleware(['auth:sanctum', 'last.seen', 'company.access:subscription', 'section:month_close'])->group(function () {
    Route::get('/month-close', [MonthCloseController::class, 'summary']);
    Route::get('/month-close/checks/{check}', [MonthCloseController::class, 'details']);
    Route::get('/month-close/checks/{check}/export', [MonthCloseController::class, 'export']);
});

Route::middleware(['auth:sanctum', 'last.seen', 'company.access:subscription', 'section:receivables'])->group(function () {
    Route::get('/receivables', [ReceivablesController::class, 'summary']);
    Route::get('/receivables/checks/{check}', [ReceivablesController::class, 'details']);
    Route::get('/receivables/checks/{check}/export', [ReceivablesController::class, 'exportCheck']);
    Route::get('/receivables/debt', [ReceivablesController::class, 'debt']);
    Route::get('/receivables/debt/{counterparty}/documents', [ReceivablesController::class, 'debtDocuments'])->whereUuid('counterparty');
    Route::get('/receivables/export', [ReceivablesController::class, 'export']);
});

Route::middleware(['auth:sanctum', 'last.seen', 'company.access:subscription', 'section:payables'])->group(function () {
    Route::get('/payables', [PayablesController::class, 'index']);
    Route::get('/payables/export', [PayablesController::class, 'export']);
    Route::get('/payables/suppliers/{supplier}', [PayablesController::class, 'supplier'])->whereUuid('supplier');
});

Route::middleware(['auth:sanctum', 'last.seen', 'company.access:subscription', 'section:automation'])
    ->prefix('automation')->group(function () {
        Route::get('/', [AutomationController::class, 'index']);
        Route::patch('/tasks/{task}', [AutomationController::class, 'updateTask'])->whereNumber('task');

        Route::middleware('company.access:owner')->group(function () {
            Route::post('/rules', [AutomationController::class, 'store']);
            Route::get('/integrations/{integration}/order-statuses', [AutomationController::class, 'orderStatuses'])
                ->whereNumber('integration')->middleware('throttle:20,1');
            Route::get('/integrations/{integration}/order-managers', [AutomationController::class, 'orderManagers'])
                ->whereNumber('integration')->middleware('throttle:20,1');
            Route::post('/rules/{rule}/preview', [AutomationController::class, 'preview'])
                ->whereNumber('rule')->middleware('throttle:6,1');
            Route::post('/rules/{rule}/run', [AutomationController::class, 'run'])
                ->whereNumber('rule')->middleware('throttle:10,1');
            Route::patch('/rules/{rule}', [AutomationController::class, 'updateRule'])->whereNumber('rule');
        });
    });
