<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Meeting;
use App\Models\User;
use App\Services\DocumentConversionService;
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

        // RSU Syifa Medika Banjarbaru: format surat resmi RSU (kop, latar, footer) seperti
        // template dokumen "Surat Undangan RSU Syifa Medika Banjarbaru".
        if ($record->company?->usesRsuLetterhead()) {
            return Pdf::loadHTML($this->rsuLetterHtml($record, 'pdf.meeting-invitation-rsu', 'Undangan Rapat', $record->creator))
                ->setPaper('a4')
                ->stream('Undangan-Rapat-'.$this->slug($record).'.pdf');
        }

        return Pdf::loadView('pdf.meeting-invitation', ['meeting' => $record])
            ->setPaper('a4')
            ->stream('Undangan-Rapat-'.$this->slug($record).'.pdf');
    }

    public function attendance(int $meeting): Response
    {
        $record = $this->resolve($meeting);

        if ($record->company?->usesRsuLetterhead()) {
            return Pdf::loadHTML($this->rsuLetterHtml($record, 'pdf.meeting-attendance-rsu', 'Daftar Hadir Rapat', $record->notulis, 'Notulis'))
                ->setPaper('a4')
                ->stream('Daftar-Hadir-Rapat-'.$this->slug($record).'.pdf');
        }

        return Pdf::loadView('pdf.meeting-attendance', ['meeting' => $record])
            ->setPaper('a4')
            ->stream('Daftar-Hadir-Rapat-'.$this->slug($record).'.pdf');
    }

    private function resolve(int $id): Meeting
    {
        $record = Meeting::query()->access()->findOrFail($id);

        $this->authorize('view', $record);

        return $record->load([
            'company', 'department', 'unit', 'meetingLocation', 'creator.unit', 'creator.department', 'notulis',
            'participants.unit',
        ]);
    }

    /**
     * Bungkus isi (undangan/daftar hadir) dengan pembangun surat resmi RSU yang sama dengan
     * PDF dokumen, memakai Document sementara (tidak disimpan) sebagai pembawa data.
     */
    private function rsuLetterHtml(Meeting $meeting, string $view, string $judul, ?User $signer, ?string $signerTitle = null): string
    {
        $document = (new Document)->forceFill([
            'title' => $judul.' '.$meeting->title,
            'content' => view($view, ['meeting' => $meeting])->render(),
            'code_number' => $meeting->doc_number ?: '-',
            'tanggal_surat' => $meeting->invitationLetterDate(),
            'company_id' => $meeting->company_id,
            'signer_name' => $signer?->name ?? '..........................',
            'signer_nip' => $signer?->nip ?? '-',
            'signer_title' => $signerTitle ?? collect([$signer?->unit?->name, $signer?->department?->name, $meeting->unit?->name, $meeting->department?->name])->filter()->first() ?? 'Penyelenggara',
            'has_stamp' => false,
            'has_double_signature' => false,
        ]);

        // Hindari lazy-load relasi tanda tangan pada model yang belum disimpan.
        $document->setRelation('signature', null)
            ->setRelation('kabidSignature', null)
            ->setRelation('kabidReviewer', null);

        return DocumentConversionService::buildHtmlForPdf($document);
    }

    private function slug(Meeting $meeting): string
    {
        return str($meeting->doc_number ?: $meeting->title)->replace('/', '-')->slug()->limit(60, '')->toString();
    }
}
