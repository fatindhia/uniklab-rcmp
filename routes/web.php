<?php

use App\Http\Controllers\Admin\ActivityLogController as AdminActivityLogController;
use App\Http\Controllers\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\HistoryController as AdminHistoryController;
use App\Http\Controllers\Admin\LabController as AdminLabController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Admin\StaffController as AdminStaffController;
use App\Http\Controllers\Admin\TimeBlockController as AdminTimeBlockController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\MicrosoftAuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\HomeController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/booking', [BookingController::class, 'create'])->name('booking.create');
Route::post('/booking', [BookingController::class, 'store'])->name('booking.store');
Route::post('/booking/availability', [BookingController::class, 'checkAvailability'])->name('booking.availability');
Route::post('/booking/pharma-labs', [BookingController::class, 'pharmaEligibleLabs'])->name('booking.pharma-labs');
Route::post('/booking/equipment-availability', [BookingController::class, 'equipmentAvailability'])->name('booking.equipment-availability');
// The ticket answers to its random access_token, not the sequential ref, so
// tickets can't be read by counting BK-001, BK-002, ... Links in emails sent
// before the switch still carry the ref: those land on Check Booking with the
// ref filled in, and the applicant adds their email to get back in.
Route::get('/bookings/{booking:access_token}', [BookingController::class, 'show'])
    ->name('bookings.show')
    ->missing(function (Request $request) {
        $value = (string) $request->route('booking');

        abort_unless(preg_match('/^BK-\d+$/i', $value) === 1, 404);

        return redirect()->route('bookings.lookup', ['ref' => strtoupper($value), 'moved' => 1]);
    });
Route::get('/check-booking', [BookingController::class, 'lookup'])->name('bookings.lookup');

Route::get('/admin/login', [AuthController::class, 'showLogin'])->name('login');
// Local Staff ID + password login — only served while SSO_ENABLED=false.
// Throttled: the password form is reachable from the open internet, so cap
// guessing at 10 attempts per minute per IP.
Route::post('/admin/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.attempt');
// Local development only: pick an account, no password. 404 everywhere else;
// see AuthController::devLoginEnabled().
Route::post('/admin/login/dev', [AuthController::class, 'devLogin'])->name('login.dev');

// Microsoft Entra ID login — only served while SSO_ENABLED=true. The callback
// path is fixed by the Redirect URI registered on the Entra app; despite the
// /api prefix it's a web route, because the state check needs the session.
Route::post('/admin/login/microsoft', [MicrosoftAuthController::class, 'redirect'])->middleware('throttle:10,1')->name('login.microsoft');
Route::get('/api/auth/microsoft/callback', [MicrosoftAuthController::class, 'callback'])->middleware('throttle:20,1')->name('login.microsoft.callback');

Route::post('/admin/logout', [AuthController::class, 'logout'])->name('logout');

// staff_member re-checks is_active and the panel role on every request, so
// losing access in Manage Staff ends a session that is already open.
Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff_member'])->group(function () {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/calendar', [AdminDashboardController::class, 'calendar'])->name('calendar');

    Route::get('/bookings', [AdminBookingController::class, 'index'])->name('bookings.index');
    Route::get('/bookings/pending', [AdminBookingController::class, 'pending'])->name('bookings.pending');
    Route::get('/bookings/research', [AdminBookingController::class, 'research'])->name('bookings.research');
    Route::get('/bookings/csl', [AdminBookingController::class, 'csl'])->name('bookings.csl');
    Route::get('/bookings/pharma', [AdminBookingController::class, 'pharma'])->name('bookings.pharma');
    Route::patch('/bookings/{booking:ref}', [AdminBookingController::class, 'update'])->name('bookings.update');
    Route::get('/bookings/{booking:ref}/details', [AdminBookingController::class, 'details'])->name('bookings.details');
    Route::get('/bookings/{booking:ref}/room-availability', [AdminBookingController::class, 'roomAvailability'])->name('bookings.room-availability');
    Route::patch('/bookings/{booking:ref}/reassign', [AdminBookingController::class, 'reassignRoom'])->name('bookings.reassign');
    Route::patch('/bookings/{booking:ref}/cancel', [AdminBookingController::class, 'cancel'])->name('bookings.cancel');

    Route::get('/labs', [AdminLabController::class, 'index'])->name('labs.index');
    Route::post('/labs', [AdminLabController::class, 'store'])->name('labs.store');
    Route::patch('/labs/{lab}', [AdminLabController::class, 'update'])->name('labs.update');
    Route::delete('/labs/{lab}', [AdminLabController::class, 'destroy'])->name('labs.destroy');

    Route::get('/schedule-block', [AdminTimeBlockController::class, 'index'])->name('time-blocks.index');
    Route::get('/schedule-block/{timeBlock}/details', [AdminTimeBlockController::class, 'details'])->name('time-blocks.details');
    Route::post('/schedule-block', [AdminTimeBlockController::class, 'store'])->name('time-blocks.store');
    Route::delete('/schedule-block/{timeBlock}', [AdminTimeBlockController::class, 'destroy'])->name('time-blocks.destroy');

    // Admin and above only — plain lab staff get every other page but not
    // these two.
    Route::middleware('admin')->group(function () {
        Route::get('/staff', [AdminStaffController::class, 'index'])->name('staff.index');
        Route::post('/staff', [AdminStaffController::class, 'store'])->name('staff.store');
        Route::patch('/staff/{user}', [AdminStaffController::class, 'update'])->name('staff.update');

        Route::get('/report', [AdminReportController::class, 'index'])->name('report');
    });

    Route::middleware('super_admin')->group(function () {
        Route::get('/activity-log', [AdminActivityLogController::class, 'index'])->name('activity-log');

        Route::get('/settings', [AdminSettingsController::class, 'index'])->name('settings.index');
        Route::patch('/settings', [AdminSettingsController::class, 'update'])->name('settings.update');
    });

    Route::get('/history', [AdminHistoryController::class, 'index'])->name('history');
});
