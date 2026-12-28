<?php

declare(strict_types=1);

use App\Http\Controllers\Wcodex\InternalApiKeyController;
use App\Http\Controllers\Wcodex\InternalCatalogController;
use App\Http\Controllers\Wcodex\InternalCompanyController;
use App\Http\Controllers\Wcodex\InternalPlatformSessionController;
use Illuminate\Support\Facades\Route;

Route::post('/wcodex/platform-session', [InternalPlatformSessionController::class, 'store']);
Route::post('/wcodex/api-keys', [InternalApiKeyController::class, 'store']);
Route::post('/wcodex/api-keys/reveal', [InternalApiKeyController::class, 'reveal']);
Route::post('/wcodex/api-keys/view', [InternalApiKeyController::class, 'view']);
Route::post('/wcodex/api-keys/regenerate', [InternalApiKeyController::class, 'regenerate']);
Route::post('/wcodex/api-keys/revoke', [InternalApiKeyController::class, 'revoke']);
Route::post('/wcodex/companies', [InternalCompanyController::class, 'store']);
Route::post('/wcodex/companies/cut', [InternalCompanyController::class, 'cut']);
Route::post('/wcodex/companies/reactivate', [InternalCompanyController::class, 'reactivate']);
Route::post('/wcodex/catalogs/document-types', [InternalCatalogController::class, 'storeDocumentType']);
Route::post('/wcodex/catalogs/document-types/toggle', [InternalCatalogController::class, 'toggleDocumentType']);
