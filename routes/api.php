<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

// Android app (1.0.3+): notifications without a session, by account id and app token
// (App\Support\MemberNotifications::appToken). 'api' has no session or cookies.
Route::get('/app/notifications', [\App\Http\Controllers\NotificationController::class, 'poll'])
    ->middleware('throttle:30,1')->name('api.app.notifications');

// Read-only API v1 for other PCG systems (docs/API.md, docs/api/openapi.yaml): bearer token
// of an API client created at /admin/api-clients, one scope per route, audited.
Route::prefix('v1')->name('api.v1.')->controller(\App\Http\Controllers\Api\V1Controller::class)->group(function () {
    Route::get('/org-units', 'orgUnits')->middleware('api.client:org.read')->name('org-units');
    Route::get('/personnel', 'personnel')->middleware('api.client:personnel.read')->name('personnel');
    Route::get('/personnel/{serial}', 'person')->middleware('api.client:personnel.read')->where('serial', '[A-Za-z0-9\-]{1,30}')->name('person');
    Route::get('/positions', 'positions')->middleware('api.client:positions.read')->name('positions');
    Route::get('/complement', 'complement')->middleware('api.client:positions.read')->name('complement');
});

// NUP attendance punches from time clocks or their middleware (docs/NUP_ATTENDANCE.md): the
// client must be the one set on the device at /admin/attendance/setup; idempotent per punch.
Route::post('/v1/attendance/punches', [\App\Http\Controllers\Api\AttendancePushController::class, 'store'])
    ->middleware('api.client:attendance.write')->name('api.v1.attendance.punches');

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});
