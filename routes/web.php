<?php

declare(strict_types=1);

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookController;
use App\Http\Controllers\CheckController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LoanController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\PreferenceController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/masuk', [AuthController::class, 'loginForm']);
Route::post('/masuk', [AuthController::class, 'login']);

Route::middleware(['auth', 'limits'])->group(function (): void {
    Route::get('/', [DashboardController::class, 'home']);
    Route::get('/pemantauan', [DashboardController::class, 'index']);
    Route::get('/akun', [AuthController::class, 'accountForm']);
    Route::get('/peminjaman', [LoanController::class, 'index']);
    Route::get('/peminjaman/periksa', [LoanController::class, 'check']);
    Route::get('/cari/anggota', [SearchController::class, 'members'])->middleware('throttle:search');
    Route::get('/cari/buku', [SearchController::class, 'books'])->middleware('throttle:search');
    Route::get('/peminjaman/{id}/kembali', [LoanController::class, 'returnForm']);
    Route::get('/pengecekan', [CheckController::class, 'index']);
    Route::get('/buku/baru', [BookController::class, 'createForm']);
    Route::get('/buku/{id}', [BookController::class, 'show']);
    Route::get('/buku/{id}/ubah', [BookController::class, 'editForm']);
    Route::get('/anggota/baru', [MemberController::class, 'createForm']);
    Route::get('/anggota/{id}', [MemberController::class, 'show']);
    Route::get('/anggota/{id}/ubah', [MemberController::class, 'editForm']);

    Route::middleware('throttle:write')->group(function (): void {
        Route::post('/keluar', [AuthController::class, 'logout']);
        Route::post('/preferensi', [PreferenceController::class, 'save']);
        Route::post('/akun', [AuthController::class, 'changePassword'])->middleware('throttle:password');

        Route::post('/peminjaman', [LoanController::class, 'create']);
        Route::post('/peminjaman/{id}/kembali', [LoanController::class, 'returnDo']);
        Route::post('/peminjaman/{id}/urungkan', [LoanController::class, 'undo']);
        Route::post('/peminjaman/{id}/perpanjang', [LoanController::class, 'renew']);
        Route::post('/peminjaman/{id}/lunas', [LoanController::class, 'payFine']);

        Route::post('/pesanan', [ReservationController::class, 'create']);
        Route::post('/pesanan/{id}/siap', [ReservationController::class, 'ready']);
        Route::post('/pesanan/{id}/batal', [ReservationController::class, 'cancel']);
        Route::post('/pesanan/{id}/tutup', [ReservationController::class, 'close']);
        Route::post('/pesanan/{id}/pulihkan', [ReservationController::class, 'restore']);

        Route::post('/buku/baru', [BookController::class, 'create']);
        Route::post('/buku/{id}/ubah', [BookController::class, 'update']);
        Route::post('/anggota/baru', [MemberController::class, 'create']);
        Route::post('/anggota/{id}/ubah', [MemberController::class, 'update']);
    });

    Route::middleware('admin')->group(function (): void {
        Route::get('/pengguna', [UserController::class, 'index']);
        Route::get('/pengguna/baru', [UserController::class, 'createForm']);
        Route::get('/pengguna/{id}/ubah', [UserController::class, 'editForm']);
        Route::get('/pengaturan', [SettingsController::class, 'form']);

        Route::middleware('throttle:write')->group(function (): void {
            Route::post('/buku/{id}/hapus', [BookController::class, 'delete']);
            Route::post('/anggota/{id}/hapus', [MemberController::class, 'delete']);
            Route::post('/pengguna/baru', [UserController::class, 'create']);
            Route::post('/pengguna/{id}/ubah', [UserController::class, 'update']);
            Route::post('/pengguna/{id}/hapus', [UserController::class, 'delete']);
            Route::post('/pengaturan', [SettingsController::class, 'save']);
        });
    });
});
