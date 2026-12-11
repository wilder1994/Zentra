<?php

declare(strict_types=1);

use App\Http\Controllers\Client\AppUserController;
use App\Http\Controllers\Client\AuthorizationController;
use App\Http\Controllers\Client\BookingController;
use App\Http\Controllers\Client\DashboardController;
use App\Http\Controllers\Client\EmployeeController;
use App\Http\Controllers\Client\InstallationController;
use App\Http\Controllers\Client\MemberController;
use App\Http\Controllers\Client\MemberTypeController;
use App\Http\Controllers\Client\ObservatoryEventController;
use App\Http\Controllers\Client\ObservatoryReportTypeController;
use App\Http\Controllers\Client\PersonnelDocumentController;
use App\Http\Controllers\Client\PetController;
use App\Http\Controllers\Client\StructureController;
use App\Http\Controllers\Client\UserController;
use App\Http\Controllers\Client\VehicleController;
use App\Http\Controllers\Ops\OperationalAlertController;
use App\Http\Controllers\Ops\SigBoardLiveController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'password.changed', 'active', 'tenancy.access', 'client.admin'])
    ->prefix('client')
    ->name('client.')
    ->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])
            ->middleware('permission:client.structures.manage|ops.sig.view')
            ->name('dashboard');
        Route::get('/sig/live.json', [SigBoardLiveController::class, 'client'])
            ->middleware('permission:client.structures.manage|ops.sig.view')
            ->name('sig.live');

        Route::get('/ops/alerts.json', [OperationalAlertController::class, 'poll'])
            ->name('ops.alerts');
        Route::post('/ops/panic', [OperationalAlertController::class, 'panic'])
            ->name('ops.panic');

        Route::middleware('permission:company.documents.view')->group(function () {
            Route::get('/documents', [PersonnelDocumentController::class, 'index'])->name('personnel-documents.index');
            Route::get('/documents/file/{document}/preview', [PersonnelDocumentController::class, 'preview'])->name('personnel-documents.preview');
            Route::get('/documents/{employee}', [PersonnelDocumentController::class, 'folder'])->name('personnel-documents.folder');
        });
        Route::get('/documents/file/{document}/download', [PersonnelDocumentController::class, 'download'])
            ->middleware('permission:company.documents.manage')
            ->name('personnel-documents.download');

        Route::get('/employees', [EmployeeController::class, 'index'])
            ->middleware('permission:company.employees.view')
            ->name('employees.index');

        Route::get('/installations', [InstallationController::class, 'index'])
            ->middleware('permission:client.structures.manage')
            ->name('installations.index');
        Route::get('/installations/{installation}', [InstallationController::class, 'show'])
            ->middleware('permission:client.structures.manage')
            ->name('installations.show');

        Route::middleware(['permission:observatory.view', 'client.module:observatory'])->group(function () {
            Route::get('/observatory/events', [ObservatoryEventController::class, 'index'])
                ->name('observatory.events.index');
            Route::get('/observatory/live.json', [ObservatoryEventController::class, 'live'])
                ->name('observatory.live');
            Route::get('/observatory/events/rows.json', [ObservatoryEventController::class, 'rows'])
                ->name('observatory.events.rows');
            Route::get('/observatory/shifts/positions', [ObservatoryEventController::class, 'shiftPositions'])
                ->name('observatory.shifts.positions');
            Route::get('/observatory/shifts/{shift}/trail', [ObservatoryEventController::class, 'shiftTrail'])
                ->whereNumber('shift')
                ->name('observatory.shifts.trail');
            Route::get('/observatory/tablero.pptx', [ObservatoryEventController::class, 'export'])
                ->name('observatory.board.export');
            Route::get('/observatory/tablero/{token}', [ObservatoryEventController::class, 'exportStatus'])
                ->name('observatory.board.export.status');
            Route::get('/observatory/tablero/{token}/archivo', [ObservatoryEventController::class, 'exportFile'])
                ->name('observatory.board.export.file');
            Route::get('/observatory/reports/create', [ObservatoryEventController::class, 'create'])
                ->name('observatory.reports.create');
            Route::post('/observatory/reports', [ObservatoryEventController::class, 'store'])
                ->name('observatory.reports.store');
            Route::get('/observatory/events/{event}', [ObservatoryEventController::class, 'show'])
                ->name('observatory.events.show');
            Route::get('/observatory/types', [ObservatoryReportTypeController::class, 'index'])
                ->name('observatory.types.index');
            Route::post('/observatory/types', [ObservatoryReportTypeController::class, 'store'])
                ->middleware('permission:observatory.events.update')
                ->name('observatory.types.store');
            Route::put('/observatory/types/{type}', [ObservatoryReportTypeController::class, 'update'])
                ->middleware('permission:observatory.events.update')
                ->name('observatory.types.update');
            Route::delete('/observatory/types/{type}', [ObservatoryReportTypeController::class, 'destroy'])
                ->middleware('permission:observatory.events.update')
                ->name('observatory.types.destroy');
            Route::patch('/observatory/events/{event}/status', [ObservatoryEventController::class, 'updateStatus'])
                ->middleware('permission:observatory.events.update')
                ->name('observatory.events.status');
            Route::post('/observatory/events/{event}/reports/{report}/move', [ObservatoryEventController::class, 'move'])
                ->middleware('permission:observatory.events.update')
                ->name('observatory.events.reports.move');
        });

        Route::get('/structures', [StructureController::class, 'index'])
            ->middleware('permission:client.structures.manage')
            ->name('structures.index');
        Route::post('/structures', [StructureController::class, 'store'])
            ->middleware('permission:client.structures.manage')
            ->name('structures.store');
        Route::get('/structures/{structure}', [StructureController::class, 'show'])
            ->middleware('permission:client.structures.manage')
            ->name('structures.show');

        Route::get('/members/export', [MemberController::class, 'export'])
            ->middleware('permission:client.members.manage')
            ->name('members.export');

        Route::middleware('permission:client.members.manage')->prefix('settings')->name('settings.')->group(function () {
            Route::get('/member-types', [MemberTypeController::class, 'index'])->name('member-types.index');
            Route::post('/member-types', [MemberTypeController::class, 'store'])->name('member-types.store');
            Route::put('/member-types/{memberType}', [MemberTypeController::class, 'update'])->name('member-types.update');
            Route::delete('/member-types/{memberType}', [MemberTypeController::class, 'destroy'])->name('member-types.destroy');
        });

        Route::get('/members', [MemberController::class, 'index'])
            ->middleware('permission:client.members.manage')
            ->name('members.index');
        Route::get('/members/create', [MemberController::class, 'create'])
            ->middleware('permission:client.members.manage')
            ->name('members.create');
        Route::post('/members', [MemberController::class, 'store'])
            ->middleware('permission:client.members.manage')
            ->name('members.store');
        Route::get('/members/{member}', [MemberController::class, 'show'])
            ->middleware('permission:client.members.manage')
            ->name('members.show');
        Route::get('/members/{member}/edit', [MemberController::class, 'edit'])
            ->middleware('permission:client.members.manage')
            ->name('members.edit');
        Route::put('/members/{member}', [MemberController::class, 'update'])
            ->middleware('permission:client.members.manage')
            ->name('members.update');

        Route::middleware(['permission:client.vehicles.manage', 'client.module:vehicles'])->group(function () {
            Route::get('/vehicles', [VehicleController::class, 'index'])->name('vehicles.index');
            Route::get('/vehicles/create', [VehicleController::class, 'create'])->name('vehicles.create');
            Route::post('/vehicles', [VehicleController::class, 'store'])->name('vehicles.store');
        });

        Route::middleware(['permission:client.authorizations.manage', 'client.module:authorizations'])->group(function () {
            Route::get('/authorizations', [AuthorizationController::class, 'index'])->name('authorizations.index');
            Route::get('/authorizations/create', [AuthorizationController::class, 'create'])->name('authorizations.create');
            Route::post('/authorizations', [AuthorizationController::class, 'store'])->name('authorizations.store');
            Route::get('/authorizations/import', [AuthorizationController::class, 'importForm'])->name('authorizations.import');
            Route::post('/authorizations/import', [AuthorizationController::class, 'import'])->name('authorizations.import.store');
            Route::get('/authorizations/members', [AuthorizationController::class, 'members'])->name('authorizations.members');
            Route::get('/authorizations/visitor', [AuthorizationController::class, 'visitor'])->name('authorizations.visitor');
            Route::get('/authorizations/{authorization}', [AuthorizationController::class, 'show'])->whereNumber('authorization')->name('authorizations.show');
            Route::patch('/authorizations/{authorization}/cancel', [AuthorizationController::class, 'cancel'])->whereNumber('authorization')->name('authorizations.cancel');
        });

        Route::middleware(['permission:client.pets.manage', 'client.module:pets'])->group(function () {
            Route::get('/pets', [PetController::class, 'index'])->name('pets.index');
            Route::get('/pets/create', [PetController::class, 'create'])->name('pets.create');
            Route::post('/pets', [PetController::class, 'store'])->name('pets.store');
            Route::get('/pets/{pet}', [PetController::class, 'show'])->name('pets.show');
        });

        Route::middleware('permission:client.app_users.manage')->group(function () {
            Route::get('/app-users', [AppUserController::class, 'index'])->name('app-users.index');
            Route::get('/app-users/create', [AppUserController::class, 'create'])->name('app-users.create');
            Route::post('/app-users', [AppUserController::class, 'store'])->name('app-users.store');
            Route::get('/app-users/{appUser}', [AppUserController::class, 'show'])->name('app-users.show');
            Route::get('/app-users/{appUser}/edit', [AppUserController::class, 'edit'])->name('app-users.edit');
            Route::put('/app-users/{appUser}', [AppUserController::class, 'update'])->name('app-users.update');
            Route::delete('/app-users/{appUser}', [AppUserController::class, 'destroy'])->name('app-users.destroy');
            Route::post('/app-users/{appUser}/resend', [AppUserController::class, 'resend'])->name('app-users.resend');

            Route::get('/descargas', [\App\Http\Controllers\Client\DownloadsController::class, 'index'])->name('downloads.index');
            Route::get('/descargas/apk', [\App\Http\Controllers\Client\DownloadsController::class, 'apk'])->name('downloads.apk');
        });

        Route::get('/users', [UserController::class, 'index'])
            ->middleware('permission:client.users.manage')
            ->name('users.index');
        Route::get('/users/create', [UserController::class, 'create'])
            ->middleware('permission:client.users.manage')
            ->name('users.create');
        Route::post('/users', [UserController::class, 'store'])
            ->middleware('permission:client.users.manage')
            ->name('users.store');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])
            ->middleware('permission:client.users.manage')
            ->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])
            ->middleware('permission:client.users.manage')
            ->name('users.update');

        Route::middleware(['permission:client.bookings.manage', 'client.module:bookings'])->prefix('bookings')->name('bookings.')->group(function () {
            Route::get('/', [BookingController::class, 'index'])->name('index');
            Route::post('/', [BookingController::class, 'store'])->name('store');
            Route::get('/members', [AuthorizationController::class, 'members'])->name('members');
            Route::get('/visitor', [AuthorizationController::class, 'visitor'])->name('visitor');
            Route::get('/zones', [BookingController::class, 'zones'])->name('zones');
            Route::post('/zones', [BookingController::class, 'storeZone'])->name('zones.store');
            Route::put('/zones/{zone}', [BookingController::class, 'updateZone'])->whereNumber('zone')->name('zones.update');
            Route::delete('/zones/{zone}', [BookingController::class, 'destroyZone'])->whereNumber('zone')->name('zones.destroy');
            Route::patch('/{booking}/approve', [BookingController::class, 'approve'])->whereNumber('booking')->name('approve');
            Route::put('/{booking}/approve', [BookingController::class, 'approveModified'])->whereNumber('booking')->name('approve.modified');
            Route::patch('/{booking}/reject', [BookingController::class, 'reject'])->whereNumber('booking')->name('reject');
            Route::patch('/{booking}/cancel', [BookingController::class, 'cancel'])->whereNumber('booking')->name('cancel');
        });
    });
