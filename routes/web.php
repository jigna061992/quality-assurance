<?php

use App\Http\Controllers\Auth\AccountStatusController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BOMCalculatorController;
use App\Http\Controllers\BOMController;
use App\Http\Controllers\BomRoutingController;
use App\Http\Controllers\ChangeHistoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\InspectionOperationController;
use App\Http\Controllers\Masters\ItemController;
use App\Http\Controllers\Masters\MachineController;
use App\Http\Controllers\Masters\MachineGroupController;
use App\Http\Controllers\Masters\MachineTypeController;
use App\Http\Controllers\Masters\ProcessController;
use App\Http\Controllers\Planning\CalendarController;
use App\Http\Controllers\Planning\LateOrderController;
use App\Http\Controllers\Planning\LoadController;
use App\Http\Controllers\Planning\ScheduleController;
use App\Http\Controllers\Quality\DefectController;
use App\Http\Controllers\Quality\FinalInspectionController;
use App\Http\Controllers\Quality\InspectionController;
use App\Http\Controllers\Quality\InspectionPlanController;
use App\Http\Controllers\Quality\RejectionReportController;
use App\Http\Controllers\Stock\BatchController;
use App\Http\Controllers\Stock\IssueController;
use App\Http\Controllers\Stock\MaterialRequestController;
use App\Http\Controllers\Stock\OutwardController;
use App\Http\Controllers\Stock\ReceiptController;
use App\Http\Controllers\Stock\StockController;
use App\Http\Controllers\Stock\StockEntryController;
use App\Http\Controllers\Users\UserController;
use App\Http\Controllers\WorkOrders\FinishedLotController;
use App\Http\Controllers\WorkOrders\MaterialIssueController;
use App\Http\Controllers\WorkOrders\ProductionProgressController;
use App\Http\Controllers\WorkOrders\WorkOrderController;
use App\Support\PlannedPages;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return to_route('dashboard');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:register')->name('register.store');
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:login')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:login')->name('password.update');
});

// For guests and signed-in users; an account that is not active is stopped before it can choose.
Route::prefix('demo')->name('demo.')->middleware('demo')->controller(DemoController::class)->group(function () {
    Route::get('/choose-industry', 'index')->name('industries');
    Route::post('/choose-industry/{industry}', 'choose')->middleware('throttle:register')->name('choose');
    Route::post('/reset', 'reset')->middleware(['auth', 'active', 'can:demo.reset'])->name('reset');
});

// The only pages for an account that is not active.
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/account/status', AccountStatusController::class)->name('account.status');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::view('/profile', 'profile.show')->name('profile');

    Route::prefix('users')->name('users.')->middleware('can:users.manage')->controller(UserController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/active', 'index')->defaults('onlyStatus', 'active')->name('active');
        Route::get('/inactive', 'index')->defaults('onlyStatus', 'inactive')->name('inactive');
        Route::get('/{user}', 'show')->whereNumber('user')->name('show');
        Route::post('/{user}/approve', 'approve')->name('approve');
        Route::post('/{user}/reject', 'reject')->name('reject');
        Route::put('/{user}/role', 'updateRole')->name('role');
        Route::put('/{user}/industry', 'moveToIndustry')->name('industry');
        Route::post('/{user}/activate', 'activate')->name('activate');
        Route::post('/{user}/deactivate', 'deactivate')->name('deactivate');
    });

    Route::prefix('boms')->name('boms.')->group(function () {
        Route::get('/', [BOMController::class, 'index'])->middleware('can:boms.view')->name('index');
        Route::get('/create', [BOMController::class, 'create'])->middleware('can:boms.create')->name('create');
        Route::post('/', [BOMController::class, 'store'])->middleware('can:boms.create')->name('store');
        Route::get('/calculator', BOMCalculatorController::class)->middleware('can:boms.calculate')->name('calculator');

        Route::whereNumber('bom')->group(function () {
            Route::get('/{bom}', [BOMController::class, 'show'])->middleware('can:boms.view')->name('show');
            Route::get('/{bom}/edit', [BOMController::class, 'edit'])->middleware('can:boms.update_draft')->name('edit');
            Route::put('/{bom}', [BOMController::class, 'update'])->middleware('can:boms.update_draft')->name('update');
            Route::get('/{bom}/routing', [BOMController::class, 'editRouting'])->middleware('can:routing.manage')->name('routing.edit');
            Route::put('/{bom}/routing', [BOMController::class, 'updateRouting'])->middleware('can:routing.manage')->name('routing.update');
            Route::post('/{bom}/activate', [BOMController::class, 'activate'])->middleware('can:boms.activate')->name('activate');
            Route::post('/{bom}/versions', [BOMController::class, 'newVersion'])->middleware('can:boms.create')->name('versions.store');
            Route::get('/{bom}/tree', [BOMController::class, 'tree'])->middleware('can:boms.view_tree')->name('tree');
        });
    });

    Route::get('/bom-routing', BomRoutingController::class)->middleware('can:boms.view')->name('bom-routing.index');

    foreach (PlannedPages::PAGES as $name => $page) {
        Route::view($page['uri'], 'coming-soon', ['title' => $page['title'], 'description' => $page['description']])->middleware("can:{$page['permission']}")->name($name);
    }

    Route::get('/inspection-operations', InspectionOperationController::class)->middleware('can:inspection_operations.view')->name('inspection-operations.index');

    Route::prefix('items')->name('items.')->controller(ItemController::class)->group(function () {
        Route::middleware('can:items.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/raw-materials', 'index')->defaults('onlyType', 'material')->name('raw-materials');
            Route::get('/finished-products', 'index')->defaults('onlyType', 'product')->name('finished-products');
            Route::get('/{item}', 'show')->whereNumber('item')->name('show');
        });

        Route::middleware('can:items.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{item}/edit', 'edit')->name('edit');
            Route::put('/{item}', 'update')->name('update');
            Route::patch('/{item}/status', 'toggleStatus')->name('status');
        });
    });

    Route::prefix('stock')->name('stock.')->group(function () {
        Route::middleware('can:stock.view')->group(function () {
            Route::get('/', [StockController::class, 'index'])->name('index');
            Route::get('/items/{item}', [StockController::class, 'show'])->whereNumber('item')->name('show');
            Route::get('/batches', [BatchController::class, 'index'])->name('batches');
            Route::get('/batches/{batch}', [BatchController::class, 'show'])->name('batches.show');
            Route::get('/entries', StockEntryController::class)->name('entries');
            // UpdateBatchStatusRequest checks who may change a status.
            Route::patch('/batches/{batch}/status', [BatchController::class, 'updateStatus'])->name('batches.status');
        });

        Route::middleware('can:stock.manage')->group(function () {
            Route::get('/receive', [ReceiptController::class, 'create'])->name('receive');
            Route::post('/receive', [ReceiptController::class, 'store'])->name('receive.store');
            Route::middleware('can:work_orders.issue_material')->group(function () {
                Route::get('/outward', [OutwardController::class, 'create'])->name('outward');
                Route::post('/outward', [OutwardController::class, 'store'])->name('outward.store');
            });
            Route::get('/items/{item}/issue', [IssueController::class, 'create'])->whereNumber('item')->name('issue');
            Route::post('/items/{item}/issue', [IssueController::class, 'store'])->name('issue.store');
            Route::post('/batches/{batch}/return', [BatchController::class, 'storeReturn'])->name('batches.return');
            Route::post('/batches/{batch}/adjust', [BatchController::class, 'storeAdjustment'])->name('batches.adjust');
        });
    });

    Route::get('/change-history', ChangeHistoryController::class)->middleware('can:audit.view')->name('change-history');

    Route::prefix('material-requests')->name('material-requests.')->controller(MaterialRequestController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:stock.view')->name('index');
        Route::get('/create', 'create')->middleware('can:material_requests.create')->name('create');
        Route::post('/', 'store')->middleware('can:material_requests.create')->name('store');
        Route::get('/{materialRequest}', 'show')->middleware('can:stock.view')->name('show');
        // MaterialRequestStatus decides which changes the user may make.
        Route::patch('/{materialRequest}/status', 'updateStatus')->middleware('can:stock.view')->name('status');
    });

    Route::prefix('work-orders')->name('work-orders.')->group(function () {
        Route::middleware('can:work_orders.view')->group(function () {
            Route::get('/', [WorkOrderController::class, 'index'])->name('index');
            Route::get('/history', [WorkOrderController::class, 'history'])->name('history');
            Route::get('/material-issue', [MaterialIssueController::class, 'index'])->name('material-issue');
            Route::get('/{workOrder}', [WorkOrderController::class, 'show'])->whereNumber('workOrder')->name('show');
            Route::get('/{workOrder}/materials', [MaterialIssueController::class, 'show'])->name('materials');
            Route::get('/lots/{lot}', FinishedLotController::class)->name('lots.show');
            // ChangeStatusRequest checks who may make the change.
            Route::patch('/{workOrder}/status', [WorkOrderController::class, 'updateStatus'])->name('status');
        });

        Route::middleware('can:work_orders.create')->group(function () {
            Route::get('/create', [WorkOrderController::class, 'create'])->name('create');
            Route::get('/preview', [WorkOrderController::class, 'preview'])->name('preview');
            Route::post('/', [WorkOrderController::class, 'store'])->name('store');
            Route::get('/{workOrder}/edit', [WorkOrderController::class, 'edit'])->name('edit');
            Route::put('/{workOrder}', [WorkOrderController::class, 'update'])->name('update');
        });

        Route::post('/{workOrder}/release', [WorkOrderController::class, 'release'])->middleware('can:work_orders.release')->name('release');

        Route::middleware('can:work_orders.issue_material')->group(function () {
            Route::post('/{workOrder}/materials/{item}/issue', [MaterialIssueController::class, 'issue'])->name('materials.issue');
            Route::post('/{workOrder}/materials/{batch}/return', [MaterialIssueController::class, 'returnMaterial'])->name('materials.return');
        });

        Route::get('/progress', [ProductionProgressController::class, 'index'])->middleware('can:work_orders.view_progress')->name('progress');
        // WorkOrderStep::canBeRecordedBy() limits operators to the steps assigned to them.
        Route::get('/progress/{step}', [ProductionProgressController::class, 'create'])->name('progress.create');
        Route::post('/progress/{step}', [ProductionProgressController::class, 'store'])->name('progress.store');
        Route::post('/entries/{entry}/reverse', [ProductionProgressController::class, 'reverse'])->middleware('can:work_orders.manage_progress')->name('entries.reverse');
        Route::patch('/steps/{step}/assignment', [ProductionProgressController::class, 'assign'])->middleware('can:work_orders.assign')->name('steps.assign');
    });

    Route::prefix('planning')->name('planning.')->group(function () {
        Route::middleware('can:planning.view')->group(function () {
            Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar');
            Route::get('/schedule', [ScheduleController::class, 'index'])->name('schedule');
            Route::get('/load', LoadController::class)->name('load');
            Route::get('/late-orders', LateOrderController::class)->name('late-orders');
        });

        Route::middleware('can:planning.manage_calendar')->group(function () {
            Route::get('/shifts/create', [CalendarController::class, 'createShift'])->name('shifts.create');
            Route::post('/shifts', [CalendarController::class, 'storeShift'])->name('shifts.store');
            Route::get('/shifts/{shift}/edit', [CalendarController::class, 'editShift'])->name('shifts.edit');
            Route::put('/shifts/{shift}', [CalendarController::class, 'updateShift'])->name('shifts.update');
            Route::post('/holidays', [CalendarController::class, 'storeHoliday'])->name('holidays.store');
            Route::post('/unavailability', [CalendarController::class, 'storeUnavailability'])->name('unavailability.store');
            Route::delete('/exceptions/{exception}', [CalendarController::class, 'destroyException'])->name('exceptions.destroy');
        });

        Route::middleware('can:planning.schedule')->group(function () {
            Route::put('/steps/{step}/slot', [ScheduleController::class, 'place'])->name('slots.place');
            Route::delete('/steps/{step}/slot', [ScheduleController::class, 'remove'])->name('slots.remove');
        });
    });

    Route::prefix('quality')->name('quality.')->group(function () {
        Route::middleware('can:quality.view')->group(function () {
            Route::get('/pending', [FinalInspectionController::class, 'pending'])->name('pending');
            Route::get('/results', [InspectionController::class, 'index'])->name('results');
            Route::get('/inspections/{inspection}', [InspectionController::class, 'show'])->name('inspections.show');
            Route::get('/inspections/{inspection}/photo', [InspectionController::class, 'photo'])->name('inspections.photo');
            Route::get('/inspection-plans', [InspectionPlanController::class, 'index'])->name('inspection-plans.index');
            Route::get('/defects', [DefectController::class, 'index'])->name('defects.index');
            Route::get('/rejection-reports', RejectionReportController::class)->name('rejection-reports');
        });

        Route::middleware('can:quality.inspect')->group(function () {
            Route::get('/lots/{lot}/inspect', [FinalInspectionController::class, 'create'])->name('inspect');
            Route::post('/lots/{lot}/inspect', [FinalInspectionController::class, 'store'])->name('inspect.store');
            Route::get('/inspections/{inspection}/correct', [FinalInspectionController::class, 'correct'])->name('inspections.correct');
            Route::post('/inspections/{inspection}/correct', [FinalInspectionController::class, 'storeCorrection'])->name('inspections.correct.store');
        });

        Route::post('/inspections/{inspection}/decision', [InspectionController::class, 'decide'])->middleware('can:quality.approve')->name('inspections.decide');

        Route::prefix('inspection-plans')->name('inspection-plans.')->middleware('can:quality.manage_plans')->controller(InspectionPlanController::class)->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{inspectionPlan}/edit', 'edit')->name('edit');
            Route::put('/{inspectionPlan}', 'update')->name('update');
            Route::patch('/{inspectionPlan}/status', 'toggleStatus')->name('status');
        });

        Route::prefix('defects')->name('defects.')->middleware('can:quality.manage_defects')->controller(DefectController::class)->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{defect}/edit', 'edit')->name('edit');
            Route::put('/{defect}', 'update')->name('update');
            Route::patch('/{defect}/status', 'toggleStatus')->name('status');
            Route::delete('/{defect}', 'destroy')->name('destroy');
        });
    });

    Route::prefix('processes')->name('processes.')->controller(ProcessController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:processes.view')->name('index');

        Route::middleware('can:processes.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{process}/edit', 'edit')->name('edit');
            Route::put('/{process}', 'update')->name('update');
            Route::patch('/{process}/status', 'toggleStatus')->name('status');
        });
    });

    Route::prefix('machine-groups')->name('machine-groups.')->controller(MachineGroupController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:machines.view')->name('index');

        Route::middleware('can:machine_groups.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{machineGroup}/edit', 'edit')->name('edit');
            Route::put('/{machineGroup}', 'update')->name('update');
            Route::patch('/{machineGroup}/status', 'toggleStatus')->name('status');
        });
    });

    Route::prefix('machine-types')->name('machine-types.')->controller(MachineTypeController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:machines.view')->name('index');

        Route::middleware('can:machine_types.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{machineType}/edit', 'edit')->name('edit');
            Route::put('/{machineType}', 'update')->name('update');
            Route::patch('/{machineType}/status', 'toggleStatus')->name('status');
        });
    });

    Route::prefix('machines')->name('machines.')->controller(MachineController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:machines.view')->name('index');

        Route::middleware('can:machines.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{machine}/edit', 'edit')->name('edit');
            Route::put('/{machine}', 'update')->name('update');
            Route::patch('/{machine}/status', 'toggleStatus')->name('status');
            Route::delete('/{machine}', 'destroy')->name('destroy');
        });
    });
});
