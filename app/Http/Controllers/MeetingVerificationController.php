<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;

/**
 * Halaman publik yang dibuka dari QR pada PDF rapat: menyatakan dokumen terbit dari DCMS.
 *
 * Tautan bertanda tangan (HMAC APP_KEY) sehingga tidak bisa ditebak atau dipalsukan. Karena
 * dibuka tanpa login, hanya data yang sudah tercetak di dokumen yang ditampilkan — tanpa
 * daftar peserta dan isi notulen.
 */
class MeetingVerificationController extends Controller
{
    /** Kode jenis di URL => nama dokumen. */
    public const JENIS = [
        'undangan' => 'Undangan Rapat',
        'absensi' => 'Daftar Hadir Rapat',
    ];

    /** Tanda tangan relatif (tanpa host) agar tetap sah di balik proxy atau saat domain berganti. */
    public static function url(Meeting $meeting, string $jenis): string
    {
        return url(URL::signedRoute('rapat.verifikasi', ['meeting' => $meeting->id, 'jenis' => $jenis], absolute: false));
    }

    public function __invoke(Request $request, int $meeting, string $jenis): Response
    {
        $record = $request->hasValidSignature(absolute: false)
            ? Meeting::with('company')->find($meeting)
            : null;

        return response()
            ->view('verifikasi.rapat', ['meeting' => $record, 'jenis' => self::JENIS[$jenis], 'keterangan' => $jenis === 'undangan' ? $record?->invitationNote() : null], $record ? 200 : 404)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private');
    }
}
