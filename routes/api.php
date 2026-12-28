<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\MetaWebhookController;
use App\Http\Controllers\Api\CorrespondenceController;
use App\Http\Controllers\Api\Resident\AuthController as ResidentAuthController;
use App\Http\Controllers\Api\Resident\DeviceController as ResidentDeviceController;
use App\Http\Controllers\Api\ObservatoryController;
use App\Http\Controllers\Api\PreAuthorizationController;
use App\Http\Controllers\Api\SupervisorFieldLogController;
use App\Http\Controllers\Api\SupervisorFieldSheetController;
use App\Http\Controllers\Api\SupervisorGeoController;
use App\Http\Controllers\Api\SupervisorObservatoryController;
use App\Http\Controllers\Api\SupervisorShiftController;
use App\Http\Controllers\Api\SupervisorTrainingController;
use App\Http\Controllers\Api\VisitorController;
use App\Http\Controllers\Public\ObservatoryApiDocsController;
use Illuminate\Support\Facades\Route;

Route::get('/webhooks/meta', [MetaWebhookController::class, 'verify']);
Route::post('/webhooks/meta', [MetaWebhookController::class, 'store']);

Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/supervision/login', [SupervisorShiftController::class, 'login']);
Route::get('/observatory/openapi.json', [ObservatoryApiDocsController::class, 'spec'])
    ->middleware(['web', 'observatory.openapi']);

Route::prefix('resident')->group(function (): void {
    Route::post('/login', [ResidentAuthController::class, 'login'])->middleware('throttle:20,1');
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/me', [ResidentAuthController::class, 'me']);
        Route::post('/logout', [ResidentAuthController::class, 'logout']);
        Route::post('/devices', [ResidentDeviceController::class, 'store'])->middleware('throttle:30,1');
    });
});

Route::middleware(['auth:sanctum', 'company.service', 'api.key.touch'])->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware('api.ability:human');

    Route::apiResource('pre-authorizations', PreAuthorizationController::class)->only(['index', 'show'])
        ->middleware('api.ability:access.pre_authorizations.read');
    Route::apiResource('pre-authorizations', PreAuthorizationController::class)->only(['store', 'destroy'])
        ->middleware('api.ability:access.pre_authorizations.write');
    Route::get('correspondence', [CorrespondenceController::class, 'index'])->middleware('api.ability:access.correspondence.read');
    Route::get('correspondence/{correspondence}', [CorrespondenceController::class, 'show'])->middleware('api.ability:access.correspondence.read');

    Route::get('visitors/search', [VisitorController::class, 'search'])->middleware('api.ability:access.visitors.read');

    Route::prefix('observatory')->group(function () {
        Route::get('/events/export', [ObservatoryController::class, 'export'])->middleware('api.ability:observatory.events.read');
        Route::get('/events', [ObservatoryController::class, 'events'])->middleware('api.ability:observatory.events.read');
        Route::post('/events', [ObservatoryController::class, 'storeEvent'])->middleware(['api.ability:observatory.events.write', 'throttle:30,1']);
        Route::get('/events/{event}', [ObservatoryController::class, 'show'])->middleware('api.ability:observatory.events.read');
        Route::patch('/events/{event}', [ObservatoryController::class, 'update'])->middleware('api.ability:observatory.events.write');
        Route::get('/risks', [ObservatoryController::class, 'risks'])->middleware('api.ability:observatory.risks.read');
        Route::get('/board', [ObservatoryController::class, 'board'])->middleware('api.ability:observatory.board.read');
        Route::get('/sites', [ObservatoryController::class, 'sites'])->middleware('api.ability:observatory.sites.read');
        Route::post('/reports', [ObservatoryController::class, 'store'])->middleware(['api.ability:observatory.reports.write', 'throttle:30,1']);
    });

    Route::middleware(['api.ability:human', 'supervisor.pro'])->prefix('supervision')->group(function () {
        Route::post('/password', [SupervisorShiftController::class, 'changePassword']);
        Route::get('/shifts/current', [SupervisorShiftController::class, 'current']);
        Route::get('/intake', [SupervisorShiftController::class, 'intake']);
        Route::put('/vehicles/{vehicle}', [\App\Http\Controllers\Api\SupervisorFleetVehicleController::class, 'update']);
        Route::post('/vehicles/{vehicle}/documents', [\App\Http\Controllers\Api\SupervisorFleetVehicleController::class, 'storeDocument']);
        Route::get('/vehicles/{vehicle}/documents/{kind}', [\App\Http\Controllers\Api\SupervisorFleetVehicleController::class, 'showDocument'])
            ->whereIn('kind', ['soat', 'technical_review']);
        Route::get('/sites', [SupervisorShiftController::class, 'sites']);
        Route::get('/offline-pack', [SupervisorShiftController::class, 'offlinePack']);
        Route::get('/posts', [SupervisorShiftController::class, 'posts']);
        Route::get('/guards', [SupervisorShiftController::class, 'guards']);
        Route::get('/shift-photo/start-selfie', [SupervisorShiftController::class, 'startSelfie']);
        Route::post('/shifts/open', [SupervisorShiftController::class, 'open']);
        Route::post('/shifts/ping', [SupervisorShiftController::class, 'ping']);
        Route::post('/shifts/pings', [SupervisorShiftController::class, 'pings']);
        Route::post('/shifts/close', [SupervisorShiftController::class, 'close']);
        Route::post('/shifts/close-draft', [SupervisorShiftController::class, 'saveCloseDraft']);
        Route::get('/shifts/close-draft/{kind}', [SupervisorShiftController::class, 'closeDraftPhoto'])
            ->whereIn('kind', ['odometer', 'selfie']);
        Route::post('/reviews', [SupervisorShiftController::class, 'review']);
        Route::post('/panic', [SupervisorShiftController::class, 'panic']);
        Route::get('/catalog', [SupervisorFieldLogController::class, 'catalog']);
        Route::post('/logs', [SupervisorFieldLogController::class, 'store']);
        Route::get('/observatory/sites', [SupervisorObservatoryController::class, 'sites']);
        Route::post('/observatory/reports', [SupervisorObservatoryController::class, 'store']);
        Route::get('/recommendations', [SupervisorFieldLogController::class, 'recommendations']);
        Route::get('/geo/installations', [SupervisorGeoController::class, 'installations']);
        Route::get('/geo/map', [SupervisorGeoController::class, 'map']);
        Route::post('/geo/requests', [SupervisorGeoController::class, 'store'])->middleware('throttle:20,1');
        Route::post('/training-topics', [SupervisorTrainingController::class, 'storeTopic'])->middleware('throttle:30,1');
        Route::get('/trainings/check', [SupervisorTrainingController::class, 'check']);
        Route::get('/sheets', [SupervisorFieldSheetController::class, 'index']);
        Route::get('/sheets/{kind}/{id}', [SupervisorFieldSheetController::class, 'show']);
    });
});
