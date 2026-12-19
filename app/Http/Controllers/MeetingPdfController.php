<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * PDF rapat: undangan rapat dan daftar hadir (absensi yang diisi notulis).
 * Akses: permission View:Meeting + rapat harus terjangkau scope access() user.
 */
class MeetingPdfController extends Controller
{
    use AuthorizesRequests;

    public function invitation(int $meeting): Response
    {
        $record = $this->resolve($meeting);

        return Pdf::loadView('pdf.meeting-invitation', ['meeting' => $record])
            ->setPaper('a4')
            ->stream('Undangan-Rapat-'.$this->slug($record).'.pdf');
    }

    public function attendance(int $meeting): Response
    {
        $record = $this->resolve($meeting);

        return Pdf::loadView('pdf.meeting-attendance', ['meeting' => $record])
            ->setPaper('a4')
            ->stream('Daftar-Hadir-Rapat-'.$this->slug($record).'.pdf');
    }

    private function resolve(int $id): Meeting
    {
        $record = Meeting::query()->access()->findOrFail($id);

        $this->authorize('view', $record);

        return $record->load([
            'company', 'department', 'unit', 'meetingLocation', 'creator', 'notulis',
            'participants.unit',
        ]);
    }

    private function slug(Meeting $meeting): string
    {
        return str($meeting->doc_number ?: $meeting->title)->replace('/', '-')->slug()->limit(60, '')->toString();
    }
}
