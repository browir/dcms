<?php

namespace App\Filament\Admin\Resources\Documents\Schemas;

use App\Filament\Admin\Resources\LetterNumbers\Schemas\LetterNumberForm;
use App\Models\Company;
use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\DocumentTemplate;
use App\Models\LetterNumber;
use App\Models\Signature;
use App\Models\Unit;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

class DocumentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([

            Placeholder::make('rejection_history')
                ->hiddenLabel()
                ->content(function ($record) {
                    if (! $record || $record->status !== Document::STATUS_REJECTED) {
                        return null;
                    }
                    $rejections = $record->rejections()->with('user')->get();
                    if ($rejections->isEmpty()) {
                        return null;
                    }

                    $html = '<div class="p-4 mb-4 text-sm text-red-800 rounded-lg bg-red-50 dark:bg-gray-800 dark:text-red-400" role="alert">';
                    $html .= '<h3 class="font-bold text-lg mb-2 flex items-center"><svg class="w-5 h-5 mr-2" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.28 7.22a.75.75 0 00-1.06 1.06L8.94 10l-1.72 1.72a.75.75 0 101.06 1.06L10 11.06l1.72 1.72a.75.75 0 101.06-1.06L11.06 10l1.72-1.72a.75.75 0 00-1.06-1.06L10 8.94 8.28 7.22z" clip-rule="evenodd"></path></svg> Riwayat Penolakan Dokumen</h3>';
                    $html .= '<ul class="list-disc pl-5 space-y-2">';
                    foreach ($rejections as $rej) {
                        $roleName = ucfirst($rej->role);
                        $date = $rej->created_at->format('d M Y H:i');
                        $html .= "<li><strong>{$rej->user->name} ({$roleName})</strong> pada {$date}: <br> <span class='italic'>\"{$rej->notes}\"</span></li>";
                    }
                    $html .= '</ul>';
                    $html .= '<p class="mt-3 font-semibold">Silakan perbaiki dokumen dan perbarui Versi Dokumen di bawah, lalu simpan.</p>';
                    $html .= '</div>';

                    return new HtmlString($html);
                })
                ->visible(fn ($record) => $record && $record->status === Document::STATUS_REJECTED)
                ->columnSpanFull(),

            /* ─── TIPE DOKUMEN ─── */
            Section::make('Tipe Dokumen')
                ->description('Pilih cara pembuatan dokumen / surat')
                ->icon('heroicon-o-squares-2x2')
                ->iconColor('primary')
                ->columnSpanFull()
                ->schema([
                    ToggleButtons::make('document_type')
                        ->hiddenLabel()
                        ->options([
                            'form' => 'Tulis Surat (Template)',
                            'file' => 'Unggah Berkas PDF',
                            'hybrid' => 'Gabungan (Teks + Lampiran)',
                        ])
                        ->icons([
                            'form' => 'heroicon-o-pencil-square',
                            'file' => 'heroicon-o-paper-clip',
                            'hybrid' => 'heroicon-o-squares-plus',
                        ])
                        ->colors([
                            'form' => 'success',
                            'file' => 'primary',
                            'hybrid' => 'warning',
                        ])
                        ->default('form')
                        ->required()
                        ->live()
                        ->inline()
                        ->afterStateUpdated(function ($state, $set) {
                            if ($state === 'file') {
                                $set('content', null);
                            } elseif ($state === 'form') {
                                $set('file_path', null);
                                $set('file_name', null);
                            }
                        }),
                ]),

            View::make('filament.admin.resources.documents.partials.document-readiness-assistant')
                ->viewData(fn (Get $get): array => self::buildReadinessAssistantData($get))
                ->columnSpanFull(),

            /* ─── IDENTITAS DOKUMEN ─── */
            Section::make('Identitas Dokumen')
                ->description('Isi informasi dasar dokumen')
                ->icon('heroicon-o-document-text')
                ->iconColor('primary')
                ->columnSpanFull()
                ->schema([
                    Select::make('letter_number_id')
                        ->label('Nomor Dokumen')
                        ->helperText('Dokumen diisi ke nomor dokumen yang sudah diambil. Belum punya nomor? Klik tombol + untuk mengambil nomor baru.')
                        ->options(fn ($livewire, Get $get): array => self::letterNumberOptions(
                            data_get($livewire, 'kelompok'),
                            $get('company_id') ?? Auth::user()?->company_id,
                        ))
                        ->searchable()
                        ->native(false)
                        ->live()
                        ->default(fn (): ?int => LetterNumber::query()->ownedIfRestricted()->whereKey(request()->integer('nomor_surat'))->value('id'))
                        ->required()
                        ->visibleOn('create')
                        ->prefixIcon('heroicon-o-hashtag')
                        ->createOptionForm(fn ($livewire): array => LetterNumberForm::components(data_get($livewire, 'kelompok')))
                        ->createOptionUsing(fn (array $data): int => LetterNumberForm::issue($data)->id)
                        ->createOptionAction(fn (Action $action) => $action
                            ->modalHeading('Ambil Nomor Dokumen')
                            ->modalSubmitActionLabel('Terbitkan Nomor')
                            ->modalWidth('3xl')
                            ->visible(fn () => Auth::user()?->can('create', LetterNumber::class) ?? false))
                        ->suffixAction(
                            Action::make('panduan_nomor')
                                ->icon('heroicon-m-question-mark-circle')
                                ->tooltip('Video Panduan Pengambilan Nomor')
                                ->color('info')
                                ->modalHeading('Panduan Pengambilan Nomor Dokumen')
                                ->modalWidth('4xl')
                                ->modalContent(fn () => view('filament.components.video-tutorial-modal', [
                                    'videoUrl' => asset('videos/panduan-penomoran-dokumen.mp4'),
                                ]))
                                ->modalSubmitAction(false)
                                ->modalCancelActionLabel('Tutup')
                        )
                        ->afterStateUpdated(function ($state, Set $set, Get $get): void {
                            foreach (self::letterNumberState($state, $get('title')) as $field => $value) {
                                $set($field, $value);
                            }
                        }),

                    TextInput::make('code_number')
                        ->label('Nomor Dokumen')
                        ->readOnly()
                        ->dehydrated(false)
                        ->visibleOn('edit')
                        ->prefixIcon('heroicon-o-hashtag')
                        ->helperText('Nomor dokumen yang sudah terbit tidak berubah.'),

                    // Kategori = jenis dokumen, selalu mengikuti nomor dokumen (diset model saat simpan).
                    Select::make('category_id')
                        ->label('Kategori Dokumen')
                        ->options(fn () => DocumentCategory::query()->whereNotNull('code')->get()->mapWithKeys(fn (DocumentCategory $c) => [$c->id => $c->option_label]))
                        ->placeholder('Mengikuti nomor dokumen')
                        ->disabled()
                        ->dehydrated(false)
                        ->native(false)
                        ->prefixIcon('heroicon-o-tag'),

                    DatePicker::make('tanggal_surat')
                        ->label('Tanggal Dokumen')
                        ->placeholder('Mengikuti nomor dokumen')
                        ->disabled()
                        ->dehydrated(false)
                        ->native(false)
                        ->displayFormat('d M Y')
                        ->prefixIcon('heroicon-o-calendar'),

                    TextInput::make('title')
                        ->label('Judul Dokumen')
                        ->required()
                        ->live(onBlur: true)
                        ->maxLength(255)
                        ->prefixIcon('heroicon-o-pencil')
                        ->placeholder('Masukkan judul dokumen'),

                    TextInput::make('version')
                        ->label('Versi Dokumen')
                        ->default('1.0')
                        ->maxLength(50)
                        ->prefixIcon('heroicon-o-document-duplicate')
                        ->helperText('Perbarui nomor versi saat merevisi dokumen yang ditolak (misal: 1.1)'),
                ]),

            /* ─── BERKAS DOKUMEN ─── */
            Section::make('Berkas Dokumen')
                ->description('Unggah berkas dokumen (PDF, Word, Excel, atau Gambar)')
                ->icon('heroicon-o-paper-clip')
                ->iconColor('success')
                ->columnSpanFull()
                ->hidden(fn ($get) => $get('document_type') === 'form')
                ->schema([
                    Hidden::make('file_name'),
                    FileUpload::make('file_path')
                        ->hiddenLabel()
                        ->live()
                        ->disk('documents')
                        ->directory('documents')
                        ->preserveFilenames()
                        ->afterStateUpdated(function ($state, callable $set, $record) {
                            if ($state) {
                                $set('file_name', basename($state));

                                // ── Duplicate File Detection ──
                                $hash = Document::computeFileHash($state);
                                if ($hash) {
                                    $existingDoc = Document::findDuplicateByHash(
                                        $hash,
                                        $record?->id
                                    );
                                    if ($existingDoc) {
                                        $title = $existingDoc->title ?? 'Tidak diketahui';
                                        $code = $existingDoc->code_number ?? '-';
                                        $deletedInfo = $existingDoc->trashed()
                                            ? ' (di Recycle Bin)'
                                            : '';

                                        Notification::make()
                                            ->title('File Duplikat Terdeteksi')
                                            ->body("File yang Anda unggah identik dengan dokumen yang sudah ada: **{$title}** [{$code}]{$deletedInfo}. Silakan gunakan dokumen tersebut atau unggah file yang berbeda.")
                                            ->danger()
                                            ->persistent()
                                            ->send();

                                        // Reset file upload
                                        $set('file_path', null);
                                        $set('file_name', null);

                                        return;
                                    }
                                    // Store hash in hidden field for saving
                                    $set('_computed_file_hash', $hash);
                                }
                            } else {
                                $set('file_name', null);
                                $set('_computed_file_hash', null);
                            }
                        })
                        ->maxSize(10240)
                        ->acceptedFileTypes([
                            'application/pdf',
                            'application/msword',
                            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                            'application/vnd.ms-excel',
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'image/jpeg',
                            'image/png',
                        ])
                        ->required(fn ($get) => in_array($get('document_type'), ['file', 'hybrid']))
                        ->helperText('Maksimal 10 MB. Format: PDF, DOC, DOCX, XLS, XLSX, JPG, PNG'),

                    // Hidden field to carry computed hash to CreateDocument/EditDocument
                    Hidden::make('_computed_file_hash'),
                ]),

            /* ─── KONTEN FORMULIR + PRATINJAU LANGSUNG (berdampingan) ─── */
            // Dua kolom bila lebar form ≥ 48rem (container query), bertumpuk bila lebih sempit.
            Grid::make(['default' => 1, '@3xl' => 2])
                ->gridContainer()
                ->columnSpanFull()
                ->hidden(fn ($get) => $get('document_type') === 'file')
                ->schema([
                    Section::make('Konten Dokumen')
                        ->description('Tulis isi dokumen menggunakan editor teks kaya atau terapkan template surat resmi')
                        ->icon('heroicon-o-pencil-square')
                        ->iconColor('info')
                        ->schema([
                            Select::make('template_id')
                                ->label('Pilih Template Surat')
                                ->placeholder('Pilih template untuk mengisi otomatis format surat...')
                                ->options(function (Get $get) {
                                    $companyId = $get('company_id') ?? Auth::user()?->company_id;

                                    $hasCompanyTemplates = $companyId && DocumentTemplate::query()->active()->where('company_id', $companyId)->exists();

                                    return DocumentTemplate::query()
                                        ->active()
                                        ->when($hasCompanyTemplates, fn ($q) => $q->where('company_id', $companyId))
                                        ->pluck('name', 'id');
                                })
                                ->searchable()
                                ->live()
                                ->dehydrated(false)
                                ->prefixIcon('heroicon-o-document-duplicate')
                                ->helperText('Memilih template akan mengisi otomatis format surat ke editor di bawah.')
                                ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                    if (! $state) {
                                        return;
                                    }
                                    $template = DocumentTemplate::find($state);
                                    if (! $template) {
                                        return;
                                    }

                                    if ($template->has_stamp) {
                                        $set('has_stamp', true);
                                    }

                                    $nomor = $get('code_number');
                                    if (! $nomor && $get('letter_number_id')) {
                                        $nomor = LetterNumber::query()->ownedIfRestricted()->find($get('letter_number_id'))?->nomor;
                                    }
                                    $nomor ??= '[NOMOR SURAT]';

                                    $tanggal = filled($get('published_at'))
                                        ? \Illuminate\Support\Carbon::parse($get('published_at'))->translatedFormat('d F Y')
                                        : now()->translatedFormat('d F Y');

                                    $signerName = filled($get('signer_name')) ? $get('signer_name') : '[Nama Penanda Tangan]';
                                    $signerNip = filled($get('signer_nip')) ? $get('signer_nip') : '[NIP Penanda Tangan]';
                                    $signerTitle = filled($get('signer_title')) ? $get('signer_title') : 'Direktur';

                                    $content = str_replace(
                                        ['{nomor_surat}', '{nomor}', '{tanggal}', '{nama_direktur}', '{nip_direktur}', '{jabatan_direktur}', '{jabatan}'],
                                        [$nomor, $nomor, $tanggal, $signerName, $signerNip, $signerTitle, $signerTitle],
                                        $template->template_content
                                    );

                                    $set('content', $content);
                                }),

                            Grid::make(['default' => 1, 'sm' => 12])
                                ->schema([
                                    Select::make('preset_signer')
                                        ->label('Profil Pejabat Penanda Tangan')
                                        ->placeholder('Pilih profil pejabat untuk mengisi data penanda tangan otomatis...')
                                        ->options(function (Get $get) {
                                            $options = [];

                                            // 1. Template Utama Direktur
                                            $options['puga'] = 'dr. Puga Sharaz Wangi, M.A.R.S. — Direktur (NIP: 01042019232)';

                                            // 2. Daftar tanda tangan digital milik akun pengguna login (KHUSUS AKUN PEMBUAT)
                                            $mySignatures = Signature::query()
                                                ->where('user_id', Auth::id())
                                                ->get();

                                            foreach ($mySignatures as $sig) {
                                                $nip = $sig->nip ? " (NIP: {$sig->nip})" : '';
                                                $options["mysig_{$sig->id}"] = "{$sig->name} — {$sig->position}{$nip} (Tanda Tangan Saya)";
                                            }

                                            // 3. User login saat ini (jika belum ada tanda tangan digital)
                                            /** @var User|null $currentUser */
                                            $currentUser = Auth::user();
                                            if ($currentUser && $mySignatures->isEmpty() && $currentUser->name !== 'dr. Puga Sharaz Wangi, M.A.R.S.') {
                                                $userNip = $currentUser->nip ? " (NIP: {$currentUser->nip})" : '';
                                                $userRole = $currentUser->unit?->name ?? $currentUser->department?->name ?? 'Pegawai';
                                                $options['self'] = "{$currentUser->name} — {$userRole}{$userNip} (Profil Akun Saya)";
                                            }

                                            // 4. Opsi manual
                                            $options['custom'] = 'Input Manual / Pejabat Lainnya...';

                                            return $options;
                                        })
                                        ->searchable()
                                        ->preload()
                                        ->native(false)
                                        ->live()
                                        ->dehydrated(false)
                                        ->columnSpan(['default' => 12, 'sm' => 12])
                                        ->prefixIcon('heroicon-o-user-circle')
                                        ->helperText('Pilih profil pejabat agar Nama, NIP, dan Jabatan terisi secara otomatis.')
                                        ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                            if (! $state) {
                                                return;
                                            }

                                            $oldName = $get('signer_name') ?: '[Nama Penanda Tangan]';
                                            $oldNip = $get('signer_nip') ?: '[NIP Penanda Tangan]';
                                            $oldTitle = $get('signer_title') ?: 'Direktur';

                                            $newName = '';
                                            $newNip = '';
                                            $newTitle = 'Direktur';

                                            if ($state === 'puga') {
                                                $newName = 'dr. Puga Sharaz Wangi, M.A.R.S.';
                                                $newNip = '01042019232';
                                                $newTitle = 'Direktur';
                                                $set('signature_id', null);
                                            } elseif (str_starts_with($state, 'mysig_')) {
                                                $sigId = (int) str_replace('mysig_', '', $state);
                                                $sig = Signature::where('user_id', Auth::id())->find($sigId);
                                                if ($sig) {
                                                    $newName = $sig->name;
                                                    $newNip = $sig->nip ?? '';
                                                    $newTitle = $sig->position;
                                                    $set('signature_id', $sig->id);
                                                }
                                            } elseif ($state === 'self') {
                                                /** @var User|null $user */
                                                $user = Auth::user();
                                                if ($user) {
                                                    $newName = $user->name;
                                                    $newNip = $user->nip ?? '';
                                                    $newTitle = $user->unit?->name ?? $user->department?->name ?? 'Pegawai';
                                                    $set('signature_id', null);
                                                }
                                            } elseif ($state === 'custom') {
                                                $set('signer_name', '');
                                                $set('signer_nip', '');
                                                $set('signature_id', null);
                                                return;
                                            }

                                            $set('signer_name', $newName);
                                            $set('signer_nip', $newNip);
                                            $set('signer_title', $newTitle);

                                            if (filled($get('content'))) {
                                                $c = $get('content');
                                                $c = str_replace(
                                                    [$oldName, $oldNip, $oldTitle, '[Nama Penanda Tangan]', '[NIP Penanda Tangan]', '{nama_direktur}', '{nip_direktur}'],
                                                    [$newName, $newNip, $newTitle, $newName, $newNip, $newName, $newNip],
                                                    $c
                                                );
                                                $set('content', $c);
                                            }
                                        }),

                                    TextInput::make('signer_title')
                                        ->label('Jabatan Penanda Tangan')
                                        ->placeholder('Contoh: Direktur / Kepala Bidang')
                                        ->default('Direktur')
                                        ->live(onBlur: true)
                                        ->columnSpan(['default' => 12, 'sm' => 4])
                                        ->prefixIcon('heroicon-o-briefcase')
                                        ->afterStateUpdated(function ($state, Set $set, Get $get, $old) {
                                            if ($state && $old && $state !== $old && filled($get('content'))) {
                                                $set('content', str_replace($old, $state, $get('content')));
                                            }
                                        }),

                                    TextInput::make('signer_name')
                                        ->label('Direktur')
                                        ->placeholder('Contoh: dr. Puga Sharaz Wangi, M.A.R.S.')
                                        ->required(fn ($get) => in_array($get('document_type'), ['form', 'hybrid']))
                                        ->live(onBlur: true)
                                        ->columnSpan(['default' => 12, 'sm' => 4])
                                        ->prefixIcon('heroicon-o-user')
                                        ->helperText('Nama pejabat yang bertanda tangan sebagai direktur.')
                                        ->afterStateUpdated(function ($state, Set $set, Get $get, $old) {
                                            if (filled($get('content'))) {
                                                $c = $get('content');
                                                $target = filled($old) ? $old : '[Nama Penanda Tangan]';
                                                $replacement = filled($state) ? $state : '[Nama Penanda Tangan]';
                                                if (str_contains($c, $target)) {
                                                    $c = str_replace($target, $replacement, $c);
                                                } elseif (str_contains($c, '[Nama Penanda Tangan]')) {
                                                    $c = str_replace('[Nama Penanda Tangan]', $replacement, $c);
                                                } elseif (str_contains($c, '{nama_direktur}')) {
                                                    $c = str_replace('{nama_direktur}', $replacement, $c);
                                                }
                                                $set('content', $c);
                                            }
                                        }),

                                    TextInput::make('signer_nip')
                                        ->label('NIP Penanda Tangan')
                                        ->placeholder('Contoh: 01042019232')
                                        ->live(onBlur: true)
                                        ->columnSpan(['default' => 12, 'sm' => 4])
                                        ->prefixIcon('heroicon-o-identification')
                                        ->afterStateUpdated(function ($state, Set $set, Get $get, $old) {
                                            if (filled($get('content'))) {
                                                $c = $get('content');
                                                $target = filled($old) ? $old : '[NIP Penanda Tangan]';
                                                $replacement = filled($state) ? $state : '[NIP Penanda Tangan]';
                                                if (str_contains($c, $target)) {
                                                    $c = str_replace($target, $replacement, $c);
                                                } elseif (str_contains($c, '[NIP Penanda Tangan]')) {
                                                    $c = str_replace('[NIP Penanda Tangan]', $replacement, $c);
                                                } elseif (str_contains($c, '{nip_direktur}')) {
                                                    $c = str_replace('{nip_direktur}', $replacement, $c);
                                                }
                                                $set('content', $c);
                                            }
                                        }),

                                    Select::make('signature_id')
                                        ->label('Tanda Tangan Anda')
                                        ->placeholder('Tanda Tangan Anda')
                                        ->options(function () {
                                            return Signature::query()
                                                ->where('user_id', Auth::id())
                                                ->get()
                                                ->mapWithKeys(fn (Signature $s) => [
                                                    $s->id => $s->name . ' — ' . $s->position . ($s->nip ? ' (NIP: ' . $s->nip . ')' : '')
                                                ])
                                                ->all();
                                        })
                                        ->searchable()
                                        ->preload()
                                        ->native(false)
                                        ->live()
                                        ->columnSpan(['default' => 12, 'sm' => 6])
                                        ->prefixIcon('heroicon-o-pencil-square')
                                        ->helperText(function () {
                                            $hasSig = Signature::query()->where('user_id', Auth::id())->exists();
                                            return $hasSig
                                                ? 'Hanya tanda tangan milik akun Anda sendiri yang dapat dibubuhkan.'
                                                : 'Anda belum memiliki tanda tangan digital. Buat di menu Dokumen > Sketch Tanda Tangan.';
                                        }),

                                    Toggle::make('has_stamp')
                                        ->label('Stempel (Syifa Medika)')
                                        ->helperText('Menampilkan stempel resmi rumah sakit pada kolom tanda tangan dokumen.')
                                        ->default(false)
                                        ->live()
                                        ->columnSpan(['default' => 12, 'sm' => 6]),

                                    Toggle::make('has_double_signature')
                                        ->label('Double Tanda Tangan (Kabid & Direktur) — Opsional')
                                        ->helperText('Aktifkan jika surat keluar memerlukan dua tanda tangan sejajar (Kabid di kiri, Direktur di kanan).')
                                        ->default(false)
                                        ->live()
                                        ->visible(fn (Get $get, ?Document $record, $livewire): bool => self::isSuratKeluarContext($get, $record, $livewire))
                                        ->columnSpan(['default' => 12, 'sm' => 6]),

                                    Select::make('kabid_signature_id')
                                        ->label('Tanda Tangan Kedua (Kiri)')
                                        ->placeholder('Pilih tanda tangan digital Anda (opsional)')
                                        ->options(fn (): array => self::mySignatureOptions())
                                        ->searchable()
                                        ->preload()
                                        ->native(false)
                                        ->live()
                                        ->visible(fn (Get $get, ?Document $record, $livewire): bool => self::isSuratKeluarContext($get, $record, $livewire) && (bool) $get('has_double_signature'))
                                        ->columnSpan(['default' => 12, 'sm' => 6])
                                        ->prefixIcon('heroicon-o-pencil-square')
                                        ->helperText('Tanda tangan Anda untuk kolom kiri, atau otomatis terisi saat Kabid ACC.'),

                                    Select::make('preset_kabid_signer')
                                        ->label('Profil Penanda Tangan Kedua (Kiri)')
                                        ->placeholder('Pilih profil pejabat atau input manual...')
                                        ->options(fn (): array => self::secondSignerProfileOptions())
                                        ->searchable()
                                        ->preload()
                                        ->native(false)
                                        ->live()
                                        ->dehydrated(false)
                                        ->visible(fn (Get $get, ?Document $record, $livewire): bool => self::isSuratKeluarContext($get, $record, $livewire) && (bool) $get('has_double_signature'))
                                        ->columnSpan(['default' => 12, 'sm' => 12])
                                        ->prefixIcon('heroicon-o-user-circle')
                                        ->helperText('Pilih profil pejabat agar Jabatan, Nama, dan NIP penanda tangan kedua terisi otomatis, atau isi manual di bawah.')
                                        ->afterStateUpdated(function ($state, Set $set) {
                                            if (! $state) {
                                                return;
                                            }

                                            if ($state === 'custom') {
                                                $set('kabid_signer_name', '');
                                                $set('kabid_signer_nip', '');
                                                $set('kabid_signature_id', null);
                                                return;
                                            }

                                            if (str_starts_with($state, 'mysig_')) {
                                                $sigId = (int) str_replace('mysig_', '', $state);
                                                $sig = Signature::where('user_id', Auth::id())->find($sigId);
                                                if ($sig) {
                                                    $set('kabid_signer_name', $sig->name);
                                                    $set('kabid_signer_nip', $sig->nip ?? '');
                                                    $set('kabid_signer_title', $sig->position);
                                                    $set('kabid_signature_id', $sig->id);
                                                }
                                                return;
                                            }

                                            if (str_starts_with($state, 'user_')) {
                                                $userId = (int) str_replace('user_', '', $state);
                                                $u = User::with(['roles', 'department', 'unit'])->find($userId);
                                                if ($u) {
                                                    $role = $u->mainRoleName();
                                                    $dept = $u->department?->name ?? $u->unit?->name;
                                                    $title = match ($role) {
                                                        'kabid' => $dept ? "Kepala Bidang {$dept}" : 'Kepala Bidang',
                                                        'direktur' => 'Direktur',
                                                        'Sekretaris' => 'Sekretaris',
                                                        default => $dept ?: 'Pejabat',
                                                    };
                                                    $set('kabid_signer_name', $u->name);
                                                    $set('kabid_signer_nip', $u->nip ?? '');
                                                    $set('kabid_signer_title', $title);
                                                    $set('kabid_signature_id', null);
                                                }
                                            }
                                        }),

                                    TextInput::make('kabid_signer_title')
                                        ->label('Jabatan Penanda Tangan Kedua')
                                        ->placeholder('Contoh: Kepala Bidang Pelayanan Medis')
                                        ->default('Kepala Bidang')
                                        ->live(debounce: 400)
                                        ->visible(fn (Get $get, ?Document $record, $livewire): bool => self::isSuratKeluarContext($get, $record, $livewire) && (bool) $get('has_double_signature'))
                                        ->columnSpan(['default' => 12, 'sm' => 4])
                                        ->prefixIcon('heroicon-o-briefcase'),

                                    TextInput::make('kabid_signer_name')
                                        ->label('Nama Penanda Tangan Kedua')
                                        ->placeholder('Ketik nama manual (atau otomatis saat Kabid ACC)')
                                        ->live(debounce: 400)
                                        ->visible(fn (Get $get, ?Document $record, $livewire): bool => self::isSuratKeluarContext($get, $record, $livewire) && (bool) $get('has_double_signature'))
                                        ->columnSpan(['default' => 12, 'sm' => 4])
                                        ->prefixIcon('heroicon-o-user'),

                                    TextInput::make('kabid_signer_nip')
                                        ->label('NIP Penanda Tangan Kedua')
                                        ->placeholder('Ketik NIP manual (opsional)')
                                        ->live(debounce: 400)
                                        ->visible(fn (Get $get, ?Document $record, $livewire): bool => self::isSuratKeluarContext($get, $record, $livewire) && (bool) $get('has_double_signature'))
                                        ->columnSpan(['default' => 12, 'sm' => 4])
                                        ->prefixIcon('heroicon-o-identification'),
                                ]),

                            RichEditor::make('content')
                                ->hiddenLabel()
                                ->live(debounce: 900)
                                ->maxLength(65535)
                                ->required(fn ($get) => in_array($get('document_type'), ['form', 'hybrid']))
                                ->helperText('Gunakan toolbar di atas untuk memformat teks'),
                        ]),

                    Section::make('Pratinjau Lembar Surat')
                        ->description('Sesuai PDF resmi. Diperbarui otomatis ±1 detik setelah berhenti mengetik.')
                        ->icon('heroicon-o-eye')
                        ->iconColor('success')
                        ->collapsible()
                        // Tetap terlihat (sticky) saat menggulir editor yang panjang; CSS di partial letter-sheet.
                        ->extraAttributes(['class' => 'dlp-sticky'])
                        ->schema([
                            View::make('filament.partials.letter-sheet')
                                ->viewData(fn (Get $get): array => self::buildLivePreviewData($get)),
                        ]),
                ]),

            /* ─── ORGANISASI ─── */
            Section::make('Organisasi')
                ->description('Tentukan perusahaan, departemen, unit, dan kategori dokumen')
                ->icon('heroicon-o-building-office-2')
                ->iconColor('warning')
                ->columnSpanFull()
                ->extraAttributes(['class' => 'relative !z-20'])
                ->schema([
                    Select::make('company_id')
                        ->label('Perusahaan')
                        ->options(fn () => Company::where('is_active', true)->pluck('name', 'id'))
                        ->searchable()
                        ->preload()
                        ->native(false)
                        ->live()
                        ->reactive()
                        ->prefixIcon('heroicon-o-building-office')
                        ->default(function () {
                            /** @var User $user */
                            $user = Auth::user();

                            return optional($user)->company_id ?? null;
                        })
                        ->disabled(function (Get $get) {
                            // Mengikuti unit & perusahaan penerbit nomor dokumen.
                            if (filled($get('letter_number_id'))) {
                                return true;
                            }

                            /** @var User $user */
                            $user = Auth::user();

                            return ! $user->hasRole(['super_admin', 'direktur']);
                        })
                        ->dehydrated()
                        ->afterStateUpdated(function (Set $set, Get $get, ?string $operation): void {
                            $set('department_id', null);
                            $set('unit_id', null);
                        })
                        ->required(),

                    Select::make('department_id')
                        ->label('Departemen')
                        ->options(function (callable $get) {
                            /** @var User $user */
                            $user = Auth::user();
                            $companyId = $get('company_id') ?? optional($user)->company_id;

                            return Department::when($companyId, fn ($q) => $q->where('company_id', $companyId))
                                ->where('is_active', true)
                                ->pluck('name', 'id');
                        })
                        ->searchable()
                        ->preload()
                        ->native(false)
                        ->live()
                        ->reactive()
                        ->prefixIcon('heroicon-o-building-office-2')
                        ->default(function () {
                            /** @var User $user */
                            $user = Auth::user();

                            return optional($user)->department_id ?? null;
                        })
                        ->disabled(function (Get $get) {
                            // Mengikuti unit & perusahaan penerbit nomor dokumen.
                            if (filled($get('letter_number_id'))) {
                                return true;
                            }

                            /** @var User $user */
                            $user = Auth::user();

                            return ! $user->hasRole(['super_admin', 'direktur']);
                        })
                        ->dehydrated()
                        ->afterStateUpdated(function (Set $set, Get $get, ?string $operation): void {
                            $set('unit_id', null);
                        })
                        ->required(),

                    Select::make('unit_id')
                        ->label('Unit')
                        ->options(function (callable $get) {
                            /** @var User $user */
                            $user = Auth::user();
                            $departmentId = $get('department_id') ?? optional($user)->department_id;

                            return Unit::when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
                                ->where('is_active', true)
                                ->pluck('name', 'id');
                        })
                        ->searchable()
                        ->preload()
                        ->native(false)
                        ->live()
                        ->reactive()
                        ->prefixIcon('heroicon-o-user-group')
                        ->default(function () {
                            /** @var User $user */
                            $user = Auth::user();

                            return optional($user)->unit_id ?? null;
                        })
                        ->disabled(function (Get $get) {
                            // Mengikuti unit & perusahaan penerbit nomor dokumen.
                            if (filled($get('letter_number_id'))) {
                                return true;
                            }

                            /** @var User $user */
                            $user = Auth::user();

                            return ! $user->hasRole(['super_admin', 'direktur', 'kabid']);
                        })
                        ->dehydrated()
                        ->required(),
                ]),

            /* ─── STATUS ─── */
            Section::make('Status Publikasi')
                ->description('Atur status awal dokumen setelah disimpan')
                ->icon('heroicon-o-cog-6-tooth')
                ->iconColor('gray')
                ->extraAttributes([
                    'class' => 'document-status-section',
                ])
                ->columnSpanFull()
                ->schema([
                    ToggleButtons::make('status')
                        ->hiddenLabel()
                        ->options(function () {
                            /** @var User|null $user */
                            $user = Auth::user();
                            $canDirectApprove = $user && ($user->can('direct_approve_document') || $user->hasRole(['direktur', 'super_admin']));

                            if ($canDirectApprove) {
                                return [
                                    'draft' => 'Draft',
                                    'approved' => 'Diterbitkan',
                                    'archived' => 'Diarsipkan',
                                ];
                            }

                            if ($user && $user->hasRole('Sekretaris')) {
                                return [
                                    'draft' => 'Draft',
                                    'pending_direktur' => 'Kirim ke Direktur',
                                    'archived' => 'Diarsipkan',
                                ];
                            }

                            return [
                                'draft' => 'Draft',
                                'pending_kabid' => 'Pending',
                                'archived' => 'Diarsipkan',
                            ];
                        })
                        ->icons([
                            'draft' => 'heroicon-o-pencil',
                            'pending_kabid' => 'heroicon-o-paper-airplane',
                            'pending_direktur' => 'heroicon-o-paper-airplane',
                            'approved' => 'heroicon-o-check-circle',
                            'archived' => 'heroicon-o-archive-box',
                        ])
                        ->colors([
                            'draft' => 'primary',
                            'pending_kabid' => 'primary',
                            'pending_direktur' => 'primary',
                            'approved' => 'primary',
                            'archived' => 'primary',
                        ])
                        ->default('draft')
                        ->required()
                        ->live()
                        ->inline()
                        ->helperText(function () {
                            /** @var User|null $user */
                            $user = Auth::user();
                            $canDirectApprove = $user && ($user->can('direct_approve_document') || $user->hasRole(['direktur', 'super_admin']));

                            $style = '<style>.hlp-desk{display:inline}.hlp-mob{display:none}@media(max-width:767px){.hlp-desk{display:none}.hlp-mob{display:inline}}</style>';

                            if ($canDirectApprove) {
                                return new HtmlString($style.'<span class="hlp-desk">Draft = simpan sementara. Diterbitkan = dokumen langsung diterbitkan &amp; aktif (akses Direktur).</span><span class="hlp-mob">Draft: simpan sementara. Diterbitkan: langsung aktif.</span>');
                            }

                            if ($user && $user->hasRole('Sekretaris')) {
                                return new HtmlString($style.'<span class="hlp-desk">Draft = simpan sementara. Kirim ke Direktur = ajukan dokumen langsung ke Direktur untuk peninjauan persetujuan.</span><span class="hlp-mob">Draft: simpan sementara. Kirim: langsung ke Direktur.</span>');
                            }

                            return new HtmlString($style.'<span class="hlp-desk">Draft = simpan sementara. Pending = ajukan dokumen untuk peninjauan persetujuan.</span><span class="hlp-mob">Draft: simpan sementara. Pending: ajukan review.</span>');
                        }),

                    Toggle::make('is_public')
                        ->label('Dokumen Publik (Terlihat oleh semua departemen)')
                        ->helperText(new HtmlString('<span class="hlp-desk">Jika diaktifkan, dokumen ini dapat dilihat oleh seluruh departemen dalam perusahaan. Jika dinonaktifkan, hanya departemen Anda yang bisa melihat.</span><span class="hlp-mob">Aktif: terlihat semua dept. Nonaktif: hanya dept. Anda.</span>'))
                        ->default(false),
                ]),

            /* ─── HAK AKSES GRANULAR ─── */
            Section::make('Hak Akses Granular Unit')
                ->description('Atur unit mana saja yang diberikan hak akses tambahan untuk membaca dokumen ini')
                ->icon('heroicon-o-key')
                ->iconColor('success')
                ->columnSpanFull()
                ->hidden()
                ->extraAttributes(['class' => 'relative !z-10'])
                ->schema([
                    Select::make('allowedUnits')
                        ->label('Unit Tambahan Yang Diizinkan Mengakses')
                        ->relationship('allowedUnits', 'name')
                        ->multiple()
                        ->searchable()
                        ->preload()
                        ->prefixIcon('heroicon-o-user-group')
                        ->placeholder('Pilih unit lain yang dapat mengakses dokumen ini...')
                        ->helperText('Kosongkan jika dokumen hanya diakses oleh unit utama dokumen ini. Jika dipilih, pegawai di unit-unit tersebut akan diberikan izin khusus untuk membaca dokumen ini.'),
                ]),

            /* ─── INFORMASI TAMBAHAN ─── */
            Section::make('Informasi Tambahan')
                ->description('Deskripsi singkat dan masa berlaku dokumen (opsional)')
                ->icon('heroicon-o-information-circle')
                ->iconColor('info')
                ->columnSpanFull()
                ->collapsible()
                ->schema([
                    Textarea::make('description')
                        ->label('Deskripsi')
                        ->rows(3)
                        ->maxLength(1000)
                        ->placeholder('Tuliskan deskripsi singkat tentang dokumen ini (opsional)...')
                        ->helperText(new HtmlString('<span class="hlp-desk">Deskripsi membantu reviewer dan pengguna lain memahami isi dokumen dengan cepat.</span><span class="hlp-mob">Bantu reviewer memahami isi dokumen.</span>')),

                    // ── Expired Date + "Berlaku Selamanya" ──
                    Toggle::make('is_permanent')
                        ->label('Berlaku Selamanya')
                        ->helperText(new HtmlString('<span class="hlp-desk">Aktifkan jika dokumen tidak memiliki batas masa berlaku.</span><span class="hlp-mob">Tanpa batas masa berlaku.</span>'))
                        ->default(true)
                        ->live()
                        ->afterStateUpdated(function (bool $state, Set $set): void {
                            if ($state) {
                                // Cleared expires_at when set to permanent
                                $set('expires_at', null);
                            }
                        })
                        ->dehydrated(false),  // Not a DB column – handled in mutateFormData

                    DatePicker::make('expires_at')
                        ->label('Berlaku Hingga (Tanggal Kedaluwarsa)')
                        ->icon('heroicon-o-calendar')
                        ->native(false)
                        ->displayFormat('d M Y')
                        ->placeholder('Pilih tanggal berakhirnya dokumen')
                        ->minDate(today()->addDay())
                        ->helperText('Sistem akan mengingatkan 30 hari sebelum kedaluwarsa.')
                        ->hidden(fn (Get $get): bool => (bool) $get('is_permanent'))
                        ->required(fn (Get $get): bool => ! (bool) $get('is_permanent')),

                    Toggle::make('is_mandatory_read')
                        ->label('Wajib Dibaca (Compliance Hub)')
                        ->helperText(new HtmlString('<span class="hlp-desk">Aktifkan agar dokumen ini muncul sebagai dokumen wajib baca untuk pegawai divisi terkait.</span><span class="hlp-mob">Dokumen wajib baca untuk divisi terkait.</span>'))
                        ->default(false),
                ]),

        ]);
    }

    private static function buildReadinessAssistantData(Get $get): array
    {
        $documentType = $get('document_type') ?: 'file';
        $title = trim((string) ($get('title') ?? ''));
        $hasFile = filled($get('file_path'));
        $hasContent = filled(trim(strip_tags((string) ($get('content') ?? ''))));
        $companyId = $get('company_id');
        $departmentId = $get('department_id');
        $unitId = $get('unit_id');
        $categoryId = $get('category_id');
        $status = $get('status') ?: 'draft';
        $isMandatoryRead = (bool) $get('is_mandatory_read');
        $isPermanent = (bool) $get('is_permanent');
        $expiresAt = $get('expires_at');

        $hasLetterNumber = filled($get('letter_number_id')) || filled($get('code_number'));

        $checklist = [
            [
                'label' => 'Nomor dokumen',
                'completed' => $hasLetterNumber,
                'description' => $hasLetterNumber
                    ? 'Dokumen diisi ke nomor dokumen yang sudah diambil.'
                    : 'Pilih nomor dokumen yang sudah diambil, atau ambil nomor baru.',
            ],
            [
                'label' => 'Judul dokumen',
                'completed' => $title !== '',
                'description' => $title !== '' ? $title : 'Tambahkan judul yang jelas agar mudah dicari.',
            ],
        ];

        if (in_array($documentType, ['file', 'hybrid'])) {
            $checklist[] = [
                'label' => 'Berkas utama',
                'completed' => $hasFile,
                'description' => $hasFile
                    ? 'Berkas sudah diunggah dan siap disimpan.'
                    : 'Unggah PDF, Word, Excel, JPG, atau PNG untuk melengkapi dokumen.',
            ];
        }

        if (in_array($documentType, ['form', 'hybrid'])) {
            $checklist[] = [
                'label' => 'Isi formulir',
                'completed' => $hasContent,
                'description' => $hasContent
                    ? 'Konten formulir sudah terisi.'
                    : 'Tambahkan isi dokumen pada editor agar informasi tidak kosong.',
            ];
        }

        $checklist[] = [
            'label' => 'Perusahaan',
            'completed' => filled($companyId),
            'description' => filled($companyId)
                ? 'Perusahaan sudah dipilih.'
                : 'Pilih perusahaan agar dokumen masuk ke struktur yang benar.',
        ];

        $checklist[] = [
            'label' => 'Departemen',
            'completed' => filled($departmentId),
            'description' => filled($departmentId)
                ? 'Departemen sudah dipilih.'
                : 'Pilih departemen untuk menentukan alur review yang tepat.',
        ];

        $checklist[] = [
            'label' => 'Unit kerja',
            'completed' => filled($unitId),
            'description' => filled($unitId)
                ? 'Unit kerja sudah dipilih.'
                : 'Pilih unit agar kepemilikan dokumen lebih presisi.',
        ];

        $checklist[] = [
            'label' => 'Kategori',
            'completed' => filled($categoryId),
            'description' => filled($categoryId)
                ? 'Kategori sudah dipilih.'
                : 'Pilih kategori agar nomor dokumen tergenerate dengan pola yang sesuai.',
        ];

        $checklist[] = [
            'label' => 'Status awal',
            'completed' => filled($status),
            'description' => self::getStatusHint($status),
        ];

        $checklist[] = [
            'label' => 'Masa berlaku',
            'completed' => $isPermanent || filled($expiresAt),
            'description' => $isPermanent
                ? 'Dokumen berlaku selamanya (tanpa batas waktu).'
                : (filled($expiresAt)
                    ? 'Tanggal kedaluwarsa dokumen sudah diatur.'
                    : 'Pilih tanggal kedaluwarsa dokumen (Berlaku Hingga).'),
        ];

        $checklist[] = [
            'label' => 'Wajib dibaca',
            'completed' => true,
            'description' => $isMandatoryRead
                ? 'Dokumen ditandai sebagai Wajib Dibaca (Compliance Hub).'
                : 'Dokumen ini opsional (tidak wajib dibaca).',
        ];

        $completedSteps = collect($checklist)->where('completed', true)->count();
        $totalSteps = count($checklist);
        $progress = $totalSteps > 0 ? (int) round(($completedSteps / $totalSteps) * 100) : 0;

        [$tone, $headline, $summary] = match (true) {
            $progress >= 100 => [
                'success',
                'Siap diproses',
                'Dokumen sudah lengkap untuk disimpan. Setelah tersimpan, Anda bisa langsung melanjutkan proses review sesuai kebutuhan.',
            ],
            $progress >= 70 => [
                'warning',
                'Hampir lengkap',
                'Tinggal sedikit lagi. Lengkapi poin yang masih kosong supaya dokumen tidak tertahan di proses berikutnya.',
            ],
            default => [
                'danger',
                'Masih perlu dilengkapi',
                'Beberapa bagian penting masih kosong. Asisten ini membantu Anda melihat apa yang perlu dibereskan terlebih dulu.',
            ],
        };

        return [
            'documentTypeLabel' => match ($documentType) {
                'file' => 'Unggah Berkas',
                'form' => 'Formulir',
                'hybrid' => 'Gabungan',
                default => 'Dokumen',
            },
            'progress' => $progress,
            'completedSteps' => $completedSteps,
            'totalSteps' => $totalSteps,
            'tone' => $tone,
            'headline' => $headline,
            'summary' => $summary,
            'checklist' => $checklist,
            'missingItems' => collect($checklist)
                ->reject(fn (array $item): bool => $item['completed'])
                ->pluck('label')
                ->values()
                ->all(),
            'codePreview' => LetterNumber::query()->ownedIfRestricted()->whereKey($get('letter_number_id'))->value('nomor') ?? $get('code_number') ?? '—',
            'codePreviewNote' => filled($get('letter_number_id')) || filled($get('code_number'))
                ? 'Dokumen ini diisi ke nomor dokumen tersebut.'
                : 'Pilih nomor dokumen yang sudah diambil, atau ambil nomor baru dengan tombol +.',
            'statusLabel' => match ($status) {
                'approved' => 'Diterbitkan',
                'archived' => 'Diarsipkan',
                default => 'Pending',
            },
            'nextStep' => self::buildNextStepMessage($documentType, $progress, $status),
        ];
    }

    /**
     * Data untuk pratinjau langsung (view filament.partials.letter-sheet) dari state form saat ini.
     */
    private static function buildLivePreviewData(Get $get): array
    {
        $content = $get('content');
        $code = $get('code_number');

        if (blank($code) && filled($get('letter_number_id'))) {
            $code = LetterNumber::query()->ownedIfRestricted()->whereKey($get('letter_number_id'))->value('nomor');
        }

        $signatureId = $get('signature_id');
        $signaturePath = null;
        if ($signatureId) {
            $sig = Signature::where('user_id', Auth::id())->find($signatureId);
            if ($sig) {
                $signaturePath = $sig->signature_path;
            }
        }

        $kabidSignatureId = $get('kabid_signature_id');
        $kabidSignaturePath = null;
        if ($kabidSignatureId) {
            $kSig = Signature::where('user_id', Auth::id())->find($kabidSignatureId);
            if ($kSig) {
                $kabidSignaturePath = $kSig->signature_path;
            }
        }

        return [
            'content' => is_string($content) ? $content : '',
            'title' => $get('title'),
            'code' => $code,
            'tanggalSurat' => $get('tanggal_surat'),
            'signerName' => $get('signer_name'),
            'signerNip' => $get('signer_nip'),
            'signerTitle' => $get('signer_title'),
            'hasStamp' => (bool) $get('has_stamp'),
            'signaturePath' => $signaturePath,
            'hasDoubleSignature' => (bool) $get('has_double_signature'),
            'kabidSignaturePath' => $kabidSignaturePath,
            'kabidSignerName' => $get('kabid_signer_name'),
            'kabidSignerNip' => $get('kabid_signer_nip'),
            'kabidSignerTitle' => $get('kabid_signer_title'),
            'badge' => 'Pratinjau Langsung',
            'note' => 'belum disimpan',
        ];
    }

    /** Nomor dokumen yang belum diisi dokumen; nomor yang diambil user sendiri tampil lebih dulu. */
    private static function letterNumberOptions(?string $kelompok = null, ?int $companyId = null): array
    {
        $companyId ??= Auth::user()?->company_id;

        return LetterNumber::query()
            ->access()
            ->maskUnreadable()
            ->available()
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->when(isset(DocumentCategory::KELOMPOK[$kelompok]), fn ($q) => $q->whereHas('category', fn ($c) => $c->where('kelompok', $kelompok)))
            ->orderByRaw('created_by = ? desc', [Auth::id()])
            ->orderByDesc('tanggal_surat')
            ->orderByDesc('nomor_urut')
            ->limit(300)
            ->get()
            ->mapWithKeys(fn (LetterNumber $letter) => [$letter->id => $letter->option_label])
            ->all();
    }

    /**
     * Nilai field form yang mengikuti nomor dokumen terpilih: jenis, tanggal, organisasi
     * penerbit, dan judul (bila judul dokumen masih kosong).
     *
     * @return array<string, mixed>
     */
    public static function letterNumberState(mixed $letterNumberId, ?string $currentTitle = null): array
    {
        $letter = filled($letterNumberId) ? LetterNumber::query()->ownedIfRestricted()->maskUnreadable()->find($letterNumberId) : null;

        if (! $letter) {
            return ['category_id' => null, 'tanggal_surat' => null];
        }

        return [
            'category_id' => $letter->category_id,
            'tanggal_surat' => $letter->tanggal_surat->toDateString(),
            'company_id' => $letter->company_id,
            'department_id' => $letter->department_id,
            'unit_id' => $letter->unit_id,
            'title' => filled($currentTitle) || $letter->isMasked ? $currentTitle : $letter->judul_surat,
        ];
    }

    private static function getStatusHint(string $status): string
    {
        return match ($status) {
            'approved' => 'Dokumen akan langsung aktif setelah disimpan.',
            'archived' => 'Dokumen disimpan sebagai arsip dan tidak masuk proses aktif.',
            default => 'Dokumen disimpan sebagai pending/draft dan bisa diajukan review setelahnya.',
        };
    }

    private static function buildNextStepMessage(string $documentType, int $progress, string $status): string
    {
        if ($progress < 100) {
            return 'Fokuskan pengisian pada item yang masih berwarna abu-abu agar dokumen cepat siap diproses.';
        }

        if ($documentType === 'hybrid') {
            return 'Dokumen gabungan sudah lengkap. Sistem akan menyimpan berkas dan konten formulir dalam satu alur.';
        }

        if ($status === 'archived') {
            return 'Dokumen siap diarsipkan. Pastikan memang belum perlu diajukan ke alur review aktif.';
        }

        return 'Dokumen siap disimpan. Setelah itu Anda bisa lanjut ke proses review dari daftar dokumen.';
    }

    /** Menentukan apakah form sedang berada dalam konteks Surat Keluar. */
    private static function isSuratKeluarContext(Get $get, ?Document $record = null, mixed $livewire = null): bool
    {
        if (property_exists($livewire ?? new \stdClass, 'kelompok') && ($livewire->kelompok ?? null) === DocumentCategory::KELOMPOK_SURAT_KELUAR) {
            return true;
        }

        if (request()->query('kelompok') === DocumentCategory::KELOMPOK_SURAT_KELUAR) {
            return true;
        }

        if ($record?->category?->kelompok === DocumentCategory::KELOMPOK_SURAT_KELUAR) {
            return true;
        }

        $categoryId = $get('category_id');
        if (filled($categoryId)) {
            return DocumentCategory::query()
                ->whereKey($categoryId)
                ->where('kelompok', DocumentCategory::KELOMPOK_SURAT_KELUAR)
                ->exists();
        }

        return false;
    }

    /** Daftar tanda tangan digital milik akun yang sedang login. */
    private static function mySignatureOptions(): array
    {
        return Signature::query()
            ->where('user_id', Auth::id())
            ->get()
            ->mapWithKeys(fn (Signature $s) => [
                $s->id => $s->name . ' — ' . $s->position . ($s->nip ? ' (NIP: ' . $s->nip . ')' : ''),
            ])
            ->all();
    }

    /** Daftar profil pejabat untuk penanda tangan kedua (Kabid / pejabat lainnya). */
    private static function secondSignerProfileOptions(): array
    {
        $options = [];

        foreach (Signature::query()->where('user_id', Auth::id())->get() as $sig) {
            $nip = $sig->nip ? " (NIP: {$sig->nip})" : '';
            $options["mysig_{$sig->id}"] = "{$sig->name} — {$sig->position}{$nip} (Tanda Tangan Saya)";
        }

        $companyId = Auth::user()?->company_id;
        User::query()
            ->with(['roles', 'department', 'unit'])
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['kabid', 'direktur', 'Sekretaris', 'manager']))
            ->orderBy('name')
            ->get()
            ->each(function (User $u) use (&$options) {
                $role = $u->roleLabel($u->mainRoleName() ?? 'Pejabat');
                $dept = $u->department?->name ?? $u->unit?->name ?? '';
                $nip = $u->nip ? " (NIP: {$u->nip})" : '';
                $options["user_{$u->id}"] = "{$u->name} — {$role}" . ($dept ? " ({$dept})" : '') . $nip;
            });

        $options['custom'] = 'Input Manual / Pejabat Lainnya...';

        return $options;
    }
}
