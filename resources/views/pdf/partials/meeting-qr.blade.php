{{-- QR ke halaman verifikasi publik. $jenis: 'undangan' atau 'absensi'. --}}
<img src="{{ \App\Support\QrCode::pngDataUri(\App\Http\Controllers\MeetingVerificationController::url($meeting, $jenis)) }}" alt="QR DCMS" style="width: 85px; height: 85px;">
