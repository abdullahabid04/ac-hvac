<?php

use App\Http\Controllers\AcController;
use App\Http\Controllers\AcGroupController;
use App\Http\Controllers\ActionDefinitionController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BulkActionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExecutionRunController;
use App\Http\Controllers\LocationsController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OperationsController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\PollingSettingsController;
use App\Http\Controllers\SimulatorController;
use App\Http\Controllers\WorkflowController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('overview')
        : redirect()->route('login');
})->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'organization'])->group(function () {
    Route::get('/overview', [DashboardController::class, 'index'])->name('overview');

    Route::get('/locations', [LocationsController::class, 'index'])->name('locations.index');
    Route::post('/locations', [LocationsController::class, 'store'])->name('locations.store');
    Route::put('/locations/{locationType}/{id}', [LocationsController::class, 'update'])
        ->whereIn('locationType', ['site', 'building', 'floor', 'space'])
        ->name('locations.update');
    Route::delete('/locations/{locationType}/{id}', [LocationsController::class, 'destroy'])
        ->whereIn('locationType', ['site', 'building', 'floor', 'space'])
        ->name('locations.destroy');

    Route::get('/air-conditioners', [AcController::class, 'index'])->name('acs.index');
    Route::post('/air-conditioners', [AcController::class, 'store'])->name('acs.store');
    Route::get('/air-conditioners/{ac}', [AcController::class, 'show'])->name('acs.show');
    Route::put('/air-conditioners/{ac}', [AcController::class, 'update'])->name('acs.update');
    Route::post('/air-conditioners/{ac}/device', [AcController::class, 'assignDevice'])->name('acs.device.assign');
    Route::post('/air-conditioners/{ac}/remote-policy', [AcController::class, 'updateRemotePolicy'])->name('acs.policy.update');
    Route::get('/air-conditioners/{ac}/control', [AcController::class, 'control'])->name('acs.control');
    Route::post('/air-conditioners/{ac}/commands', [AcController::class, 'command'])->name('acs.commands.store');
    Route::get('/commands/{command}', [AcController::class, 'commandStatus'])->name('commands.show');

    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
    Route::get('/activity', [ActivityController::class, 'index'])->name('activity.index');

    /*
    |--------------------------------------------------------------------------
    | Operations & automation
    |--------------------------------------------------------------------------
    */
    Route::prefix('operations')->name('operations.')->group(function () {
        Route::get('/', [OperationsController::class, 'index'])->name('index');
        Route::post('/targets/preview', [BulkActionController::class, 'preview'])->name('targets.preview');

        Route::get('/groups', [AcGroupController::class, 'index'])->name('groups.index');
        Route::post('/groups', [AcGroupController::class, 'store'])->name('groups.store');
        Route::get('/groups/{group}', [AcGroupController::class, 'show'])->name('groups.show');
        Route::put('/groups/{group}', [AcGroupController::class, 'update'])->name('groups.update');
        Route::delete('/groups/{group}', [AcGroupController::class, 'destroy'])->name('groups.destroy');
        Route::post('/groups/{group}/status', [AcGroupController::class, 'updateStatus'])->name('groups.status');
        Route::post('/groups/{group}/members', [AcGroupController::class, 'addMembers'])->name('groups.members.store');
        Route::post('/groups/{group}/members/remove', [AcGroupController::class, 'removeMembers'])->name('groups.members.remove-many');
        Route::delete('/groups/{group}/members/{ac}', [AcGroupController::class, 'removeMember'])->name('groups.members.destroy');

        Route::get('/actions', [ActionDefinitionController::class, 'index'])->name('actions.index');
        Route::post('/actions', [ActionDefinitionController::class, 'store'])->name('actions.store');
        Route::put('/actions/{action}', [ActionDefinitionController::class, 'update'])->name('actions.update');
        Route::post('/actions/{action}/status', [ActionDefinitionController::class, 'updateStatus'])->name('actions.status');
        Route::post('/actions/{action}/duplicate', [ActionDefinitionController::class, 'duplicate'])->name('actions.duplicate');
        Route::delete('/actions/{action}', [ActionDefinitionController::class, 'destroy'])->name('actions.destroy');

        Route::get('/workflows', [WorkflowController::class, 'index'])->name('workflows.index');
        Route::post('/workflows', [WorkflowController::class, 'store'])->name('workflows.store');
        Route::get('/workflows/{workflow}', [WorkflowController::class, 'show'])->name('workflows.show');
        Route::put('/workflows/{workflow}', [WorkflowController::class, 'update'])->name('workflows.update');
        Route::post('/workflows/{workflow}/status', [WorkflowController::class, 'updateStatus'])->name('workflows.status');
        Route::post('/workflows/{workflow}/duplicate', [WorkflowController::class, 'duplicate'])->name('workflows.duplicate');
        Route::delete('/workflows/{workflow}', [WorkflowController::class, 'destroy'])->name('workflows.destroy');
        Route::post('/workflows/{workflow}/steps', [WorkflowController::class, 'storeStep'])->name('workflows.steps.store');
        Route::put('/workflows/{workflow}/steps/{step}', [WorkflowController::class, 'updateStep'])->name('workflows.steps.update');
        Route::post('/workflows/{workflow}/steps/reorder', [WorkflowController::class, 'reorderSteps'])->name('workflows.steps.reorder');
        Route::delete('/workflows/{workflow}/steps/{step}', [WorkflowController::class, 'destroyStep'])->name('workflows.steps.destroy');
        Route::post('/workflows/{workflow}/run', [WorkflowController::class, 'run'])->name('workflows.run');

        Route::get('/schedules', [ScheduleController::class, 'index'])->name('schedules.index');
        Route::post('/schedules', [ScheduleController::class, 'store'])->name('schedules.store');
        Route::get('/schedules/{schedule}', [ScheduleController::class, 'show'])->name('schedules.show');
        Route::put('/schedules/{schedule}', [ScheduleController::class, 'update'])->name('schedules.update');
        Route::delete('/schedules/{schedule}', [ScheduleController::class, 'destroy'])->name('schedules.destroy');
        Route::post('/schedules/{schedule}/status', [ScheduleController::class, 'updateStatus'])->name('schedules.status');
        Route::post('/schedules/{schedule}/run', [ScheduleController::class, 'run'])->name('schedules.run');

        Route::get('/bulk', [BulkActionController::class, 'create'])->name('bulk.create');
        Route::post('/bulk', [BulkActionController::class, 'store'])->name('bulk.store');

        Route::get('/runs', [ExecutionRunController::class, 'index'])->name('runs.index');
        Route::get('/runs/{run}', [ExecutionRunController::class, 'show'])->name('runs.show');
        Route::post('/runs/{run}/cancel', [ExecutionRunController::class, 'cancel'])->name('runs.cancel');
        Route::post('/runs/{run}/items/{item}/retry', [ExecutionRunController::class, 'retryItem'])->name('runs.items.retry');
    });

    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::post('/reports', [ReportController::class, 'store'])->name('reports.store');
    Route::get('/reports/{report}/download', [ReportController::class, 'download'])->name('reports.download');
    Route::delete('/reports/{report}', [ReportController::class, 'destroy'])->name('reports.destroy');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');

    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::put('/settings/organization', [SettingsController::class, 'updateOrganization'])->name('settings.organization.update');
    Route::put('/settings/profile', [SettingsController::class, 'updateProfile'])->name('settings.profile.update');
    Route::put('/settings/password', [SettingsController::class, 'updatePassword'])->name('settings.password.update');
    Route::put('/settings/notifications', [SettingsController::class, 'updateNotificationPreferences'])->name('settings.notifications.update');
    Route::put('/settings/policy', [SettingsController::class, 'updatePolicy'])->name('settings.policy.update');
    Route::get('/settings/polling', [PollingSettingsController::class, 'edit'])->name('settings.polling.edit');
    Route::put('/settings/polling', [PollingSettingsController::class, 'update'])->name('settings.polling.update');

    if (app()->environment('local')) {
        Route::get('/dev/simulator', [SimulatorController::class, 'index'])->name('dev.simulator');
        Route::post('/dev/simulator/action', [SimulatorController::class, 'action'])->name('dev.simulator.action');
    }
});
