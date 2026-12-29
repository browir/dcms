<?php

use App\Http\Controllers\AgendaNoticeController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\DocumentFileController;
use App\Http\Controllers\IncomingLetterFileController;
use App\Http\Controllers\MeetingPdfController;
use App\Http\Controllers\MeetingVerificationController;
use App\Http\Controllers\NotulenController;
use App\Http\Controllers\PushSubscriptionController;
use Filament\Http\Middleware\Authenticate;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    // Login SSO yang gagal dikembalikan package ke "/" dengan pesan error —
    // teruskan langsung ke halaman login supaya pesannya tidak hilang di redirect berikutnya.
    if (session()->has('errors')) {
        session()->reflash();

        return redirect()->route('filament.admin.auth.login');
    }

    return redirect('/admin');
});

if (config('app.debug')) {
    Route::get('/dev-login-superadmin', function () {
        $user = \App\Models\User::find(282);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        \Filament\Facades\Filament::auth()->login($user);
        session()->regenerate();
        return redirect('/admin/documents?kelompok=dokumen');
    });
}

// Halaman verifikasi kode 2FA — dapat diakses tanpa auth penuh
// (user sudah lulus password, tapi belum masuk penuh)
Route::get('/admin/two-factor-challenge', \App\Filament\Pages\Auth\TwoFactorChallenge::class)
    ->name('filament.admin.auth.two-factor-challenge')
    ->middleware(['web']);


// Logo aplikasi — publik (dipakai di favicon & halaman login sebelum auth).
// Disajikan langsung dari disk, tidak bergantung symlink public/storage.
Route::get('/branding/logo', [BrandingController::class, 'logo'])->name('branding.logo');
Route::get('/branding/logo/preview', [BrandingController::class, 'preview'])->name('branding.preview');

Route::get('/api/push-subscriptions/vapid-key', [PushSubscriptionController::class, 'vapidPublicKey'])->name('push.vapid');

Route::middleware(['web', 'auth'])->group(function () {
    Route::post('/api/push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push.store');
    Route::post('/api/push-subscriptions/send-test', [PushSubscriptionController::class, 'sendTestNotification'])->name('push.send-test');
    Route::delete('/api/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.destroy');
});

// File dokumen untuk API integrasi — link bertanda tangan & berbatas waktu (tanpa login).
Route::get('/dokumen/file/{path}', [DocumentFileController::class, 'signed'])
    ->where('path', '.*')
    ->middleware('signed')
    ->name('documents.serve.signed');

// Surat pemberitahuan kegiatan — link bertanda tangan untuk n8n / grup WhatsApp (tanpa login).
Route::get('/kegiatan/{agenda}/surat/unduh', [AgendaNoticeController::class, 'signed'])
    ->middleware('signed')
    ->name('kegiatan.surat.signed');

// Verifikasi keaslian PDF rapat dari QR (tanpa login). Tanda tangan dicek di controller
// supaya tautan tidak sah menampilkan halaman "tidak terverifikasi", bukan galat 403.
Route::get('/verifikasi/rapat/{meeting}/{jenis}', MeetingVerificationController::class)
    ->whereNumber('meeting')
    ->whereIn('jenis', array_keys(MeetingVerificationController::JENIS))
    ->middleware('throttle:60,1')
    ->name('rapat.verifikasi');

// Scan surat masuk: dipakai panel admin DAN portal pengirim eksternal, jadi memakai 'auth' biasa
// (Authenticate Filament mengecek akses panel admin). Hak akses dicek IncomingLetterPolicy::view.
Route::get('/surat-masuk/{incomingLetter}/file', IncomingLetterFileController::class)
    ->middleware('auth')
    ->name('surat-masuk.file');

Route::middleware([Authenticate::class])->group(function () {
    // Foto profil langsung dari disk "public" — cadangan bila public/storage belum di-symlink
    // (php artisan storage:link). Dipakai otomatis oleh User::getFilamentAvatarUrl().
    Route::get('/media/avatar/{user}', function (\App\Models\User $user) {
        $path = $user->avatar_url;
        abort_unless(filled($path) && \Illuminate\Support\Facades\Storage::disk('public')->exists($path), 404);

        return \Illuminate\Support\Facades\Storage::disk('public')->response($path, null, [
            'Cache-Control' => 'private, max-age=604800',
        ]);
    })->whereNumber('user')->name('user.avatar');

    Route::get('/notulen/view/{id}', [NotulenController::class, 'view'])->name('notulen.view');
    Route::get('/kegiatan/{agenda}/surat', [AgendaNoticeController::class, 'show'])->name('kegiatan.surat');
    Route::get('/rapat/{meeting}/undangan', [MeetingPdfController::class, 'invitation'])->whereNumber('meeting')->name('rapat.undangan');
    Route::get('/rapat/{meeting}/absensi', [MeetingPdfController::class, 'attendance'])->whereNumber('meeting')->name('rapat.absensi');

    // File dokumen resmi (disk privat) — dicek login + hak akses dokumen
    Route::get('/storage/documents/{path}', [DocumentFileController::class, 'show'])
        ->where('path', '.*')
        ->name('documents.serve');

    // Unduh & pratinjau PDF / Word dokumen resmi
    Route::get('/documents/{document}/pdf', [DocumentFileController::class, 'downloadPdf'])->name('documents.pdf.download');
    Route::get('/documents/{document}/stream-pdf', [DocumentFileController::class, 'streamPdf'])->name('documents.pdf.stream');
    Route::get('/documents/{document}/word', [DocumentFileController::class, 'downloadWord'])->name('documents.word.download');
});
