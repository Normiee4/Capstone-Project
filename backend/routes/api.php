<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\ModuleRecordController;
use App\Http\Controllers\OrderTracking\AccountingApprovalController;
use App\Http\Controllers\OrderTracking\Bitrix24EventController;
use App\Http\Controllers\OrderTracking\ChequeController;
use App\Http\Controllers\OrderTracking\CollectionController;
use App\Http\Controllers\OrderTracking\CommentController;
use App\Http\Controllers\OrderTracking\DashboardController;
use App\Http\Controllers\OrderTracking\DealController;
use App\Http\Controllers\OrderTracking\DeliveryController;
use App\Http\Controllers\OrderTracking\ImportFailureController;
use App\Http\Controllers\OrderTracking\InventoryController;
use App\Http\Controllers\OrderTracking\InvoiceController;
use App\Http\Controllers\OrderTracking\InvoiceDocumentController;
use App\Http\Controllers\OrderTracking\LookupController;
use App\Http\Controllers\OrderTracking\ProductController;
use App\Http\Controllers\OrderTracking\PurchaseOrderController;
use App\Http\Controllers\OrderTracking\StageAssignmentController;
use App\Http\Controllers\OrderTracking\StageHandlerController;
use App\Http\Controllers\OrderTracking\StageMoveController;
use App\Http\Controllers\OrderTracking\SupplierController;
use App\Http\Controllers\OrderTracking\TechnicalController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/auth/refresh', [AuthController::class, 'refresh'])->middleware('throttle:login');
    Route::post('/auth/password-reset-request', [PasswordResetController::class, 'request'])->middleware('throttle:login');
    Route::post('/auth/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:login');
    Route::post('/auth/accept-invitation', [InvitationController::class, 'accept'])->middleware('throttle:login');
    Route::post('/order-tracking/bitrix24/events', Bitrix24EventController::class)->middleware('throttle:bitrix24');

    Route::middleware(['auth:sanctum', 'user.active'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);

        Route::prefix('order-tracking')->middleware('can:tracking.import.retry')->group(function () {
            Route::get('/import-failures', [ImportFailureController::class, 'index']);
            Route::post('/import-failures/{failure}/retry', [ImportFailureController::class, 'retry']);
        });

        Route::prefix('order-tracking')->group(function () {
            Route::post('/deals', [DealController::class, 'store'])
                ->middleware('can:tracking.import.retry');
            Route::get('/deals', [DealController::class, 'index'])
                ->middleware('can:tracking.view');
            Route::get('/deals/{deal}', [DealController::class, 'show'])
                ->middleware('can:tracking.view,deal');
            Route::get('/deals/{deal}/timeline', [DealController::class, 'timeline'])
                ->middleware('can:tracking.view,deal');
            Route::get('/lookups/{type}', [LookupController::class, 'show'])
                ->middleware('can:tracking.view');
            Route::get('/my-stages', [DealController::class, 'myStages'])
                ->middleware('can:tracking.view');
            Route::get('/dashboard', [DashboardController::class, 'show'])
                ->middleware('can:tracking.view');
            Route::get('/stage-assignments', [StageAssignmentController::class, 'index'])
                ->middleware('can:tracking.assign');
            Route::put('/stage-assignments/{user}', [StageAssignmentController::class, 'update'])
                ->middleware('can:tracking.assign');

            Route::get('/deals/{deal}/accounting/unpaid-deals', [AccountingApprovalController::class, 'unpaidDeals'])
                ->middleware('can:tracking.act');
            Route::post('/deals/{deal}/accounting/validate', [AccountingApprovalController::class, 'validate'])
                ->middleware('can:tracking.act');
            Route::post('/deals/{deal}/accounting/approve', [AccountingApprovalController::class, 'approve'])
                ->middleware('can:tracking.stage.approve');
            Route::post('/deals/{deal}/accounting/hold', [AccountingApprovalController::class, 'hold'])
                ->middleware('can:tracking.stage.approve');
            Route::post('/deals/{deal}/accounting/release', [AccountingApprovalController::class, 'release'])
                ->middleware('can:tracking.stage.approve');
            Route::post('/deals/{deal}/accounting/return', [AccountingApprovalController::class, 'returnDeal'])
                ->middleware('can:tracking.stage.approve');
            Route::get('/deals/{deal}/purchase-orders', [PurchaseOrderController::class, 'index'])
                ->middleware('can:tracking.view,deal');
            Route::post('/deals/{deal}/purchase-orders', [PurchaseOrderController::class, 'store']);
            Route::post('/purchase-orders/restock', [PurchaseOrderController::class, 'storeRestock'])
                ->middleware('can:tracking.act');
            Route::patch('/purchase-orders/{po}', [PurchaseOrderController::class, 'update'])
                ->middleware('can:tracking.act');
            Route::get('/products', [ProductController::class, 'index'])
                ->middleware('can:tracking.view');
            Route::post('/products', [ProductController::class, 'store'])
                ->middleware('can:tracking.act');
            Route::get('/products/{product}/units', [ProductController::class, 'units'])
                ->middleware('can:tracking.view');
            Route::patch('/products/{product}', [ProductController::class, 'update'])
                ->middleware('can:tracking.act');
            Route::get('/suppliers', [SupplierController::class, 'index'])
                ->middleware('can:tracking.view');
            Route::post('/suppliers', [SupplierController::class, 'store'])
                ->middleware('can:tracking.act');
            Route::patch('/suppliers/{supplier}', [SupplierController::class, 'update'])
                ->middleware('can:tracking.act');
            Route::get('/purchase-orders/{po}/preview', [PurchaseOrderController::class, 'preview']);
            Route::post('/purchase-orders/{po}/generate', [PurchaseOrderController::class, 'generate']);
            Route::post('/purchase-orders/{po}/cheques', [ChequeController::class, 'store']);
            Route::get('/purchase-orders/{po}/cheques', [ChequeController::class, 'index']);
            Route::get('/cheques/{cheque}/print', [ChequeController::class, 'print']);
            Route::get('/purchase-orders/lookup/{po_number}', [InventoryController::class, 'lookup'])
                ->middleware('can:tracking.act');
            Route::post('/receiving-reports', [InventoryController::class, 'receive'])
                ->middleware('can:tracking.act');
            Route::patch('/receiving-reports/{rr}', [InventoryController::class, 'update'])
                ->middleware('can:tracking.act');
            Route::post('/receiving-reports/{rr}/post', [InventoryController::class, 'post'])
                ->middleware('can:tracking.act');
            Route::get('/deals/{deal}/receiving-reports', [InventoryController::class, 'index'])
                ->middleware('can:tracking.view,deal');
            Route::post('/deals/{deal}/inventory/route', [TechnicalController::class, 'route'])
                ->middleware('can:tracking.act');
            Route::post('/deals/{deal}/technical/approve', [TechnicalController::class, 'approve'])
                ->middleware('can:tracking.stage.approve');
            Route::get('/deals/{deal}/technical', [TechnicalController::class, 'show'])
                ->middleware('can:tracking.view,deal');
            Route::post('/deals/{deal}/invoice/preview', [InvoiceController::class, 'preview']);
            Route::post('/deals/{deal}/invoice/issue', [InvoiceController::class, 'issue']);
            Route::post('/deals/{deal}/deliveries', [DeliveryController::class, 'schedule']);
            Route::post('/deliveries/{delivery}/confirm', [DeliveryController::class, 'confirm']);
            Route::get('/deliveries', [DeliveryController::class, 'board'])
                ->middleware('can:tracking.view');
            Route::get('/deals/{deal}/delivery/stickers', [DeliveryController::class, 'stickers'])
                ->middleware('can:tracking.view,deal');
            Route::get('/deals/{deal}/delivery/proof-photo', [DeliveryController::class, 'proofPhoto'])
                ->middleware('can:tracking.view,deal');
            Route::post('/deals/{deal}/payments', [CollectionController::class, 'recordPayment']);
            Route::post('/deals/{deal}/collection/2307', [CollectionController::class, 'record2307']);
            Route::get('/deals/{deal}/collection', [CollectionController::class, 'show'])
                ->middleware('can:tracking.view,deal');
            Route::get('/reports/unpaid', [CollectionController::class, 'unpaidReport'])
                ->middleware('can:tracking.view');
            Route::post('/deals/{deal}/stages/{stage}/move', [StageMoveController::class, 'move']);
            Route::put('/deals/{deal}/stages/{stage}/handler', [StageHandlerController::class, 'update'])
                ->middleware('can:tracking.view');
            Route::post('/deals/{deal}/stages/{stage}/comments', [CommentController::class, 'store'])
                ->middleware('can:tracking.view,deal');
            Route::get('/deals/{deal}/comments', [CommentController::class, 'index'])
                ->middleware('can:tracking.view,deal');
            Route::get('/deals/{deal}/stages/{stage}/assignees', [CommentController::class, 'assignees'])
                ->middleware('can:tracking.view,deal');
            Route::get('/mentions', [CommentController::class, 'mentions'])
                ->middleware('can:tracking.view');
            Route::get('/deals/{deal}/documents/{type}', [InvoiceDocumentController::class, 'show'])
                ->middleware('can:tracking.view,deal');
        });

        Route::get('/users', [UserController::class, 'index'])->middleware('can:users.view');
        Route::post('/users', [UserController::class, 'store'])->middleware('can:users.create');
        Route::get('/users/{user}', [UserController::class, 'show'])->middleware('can:users.view,user');
        Route::put('/users/{user}', [UserController::class, 'update'])->middleware('can:users.update,user');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware('can:users.delete,user');
        Route::post('/users/{user}/password-reset', [UserController::class, 'sendPasswordReset'])->middleware('can:users.reset_password,user');

        Route::post('/users/invitations', [UserController::class, 'invite'])->middleware('can:users.invite');
        Route::post('/users/{user}/invitation', [UserController::class, 'resendInvite'])->middleware('can:users.invite,user');

        // Super Admin dashboard
        Route::get('/roles', [RoleController::class, 'index'])->middleware('can:users.invite');
        Route::get('/departments', [DepartmentController::class, 'index'])->middleware('can:users.view');
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('can:audit.view');
        Route::get('/monitoring/activity', [ActivityController::class, 'index'])->middleware('can:tracking.view');

        // Module Registry
        Route::get('/modules', [ModuleController::class, 'index']);
        Route::get('/modules/overview', [ModuleController::class, 'overview'])->middleware('can:monitoring.view');
        Route::post('/modules', [ModuleController::class, 'store'])->middleware('can:modules.manage');
        Route::get('/modules/{module}', [ModuleController::class, 'show']);
        Route::put('/modules/{module}', [ModuleController::class, 'update'])->middleware('can:modules.manage');
        Route::patch('/modules/{module}/status', [ModuleController::class, 'updateStatus'])->middleware('can:modules.manage');
        Route::delete('/modules/{module}', [ModuleController::class, 'destroy'])->middleware('can:modules.manage');
        Route::get('/modules/{module}/sync-runs', [ModuleController::class, 'syncRuns'])->middleware('can:modules.manage');

        Route::put('/modules/{module}/pipeline-rules', [ModuleController::class, 'updatePipelineRules'])->middleware('can:modules.manage');
        Route::post('/modules/{module}/pipeline/validate', [ModuleController::class, 'validatePipeline'])->middleware('can:pipeline.run,module');
        Route::post('/modules/{module}/import', [ModuleController::class, 'import']);

        Route::get('/modules/{module}/records', [ModuleRecordController::class, 'index'])->middleware('can:records.view');
        Route::post('/modules/{module}/records', [ModuleRecordController::class, 'store'])->middleware('can:records.create');
        Route::put('/modules/{module}/records/{record}', [ModuleRecordController::class, 'update'])->middleware('can:records.update,record');
        Route::patch('/modules/{module}/records/{record}/archive', [ModuleRecordController::class, 'archive'])->middleware('can:records.archive,record');

        // Backups
        Route::prefix('backups')->middleware('can:backups.manage')->group(function () {
            Route::get('/', [BackupController::class, 'index']);
            Route::post('/', [BackupController::class, 'store']);
            Route::put('/settings', [BackupController::class, 'updateSettings']);
            Route::post('/{backup}/restore', [BackupController::class, 'restore']);
        });
    });
});
