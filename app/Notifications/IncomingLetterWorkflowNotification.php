<?php

namespace App\Notifications;

use App\Models\IncomingLetter;
use App\Notifications\Channels\N8nWhatsAppChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Notifikasi tiap langkah alur surat masuk (portal → sekre → direktur → PIC → selesai).
 * Link otomatis ke panel yang benar: /portal untuk pengirim eksternal, /admin untuk internal.
 *
 * Sengaja TIDAK ShouldQueue (lihat ActionItemPicAssignedNotification: produksi tanpa worker).
 */
class IncomingLetterWorkflowNotification extends Notification
{
    public function __construct(
        public IncomingLetter $letter,
        public string $type,
        public string $title,
        public string $message,
    ) {}

    public function via(object $notifiable): array
    {
        // 'database' & webpush dulu, mail terakhir: channel yang gagal menghentikan channel sesudahnya.
        $channels = ['database', WebPushChannel::class, N8nWhatsAppChannel::class];

        if (filled($notifiable->email ?? null)) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function url(object $notifiable): string
    {
        return ($notifiable->is_external ?? false)
            ? url('/portal/surat/'.$this->letter->id)
            : url('/admin/surat-masuk/'.$this->letter->id);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $ref = $this->letter->nomor_agenda ?? $this->letter->tracking_code;

        return (new MailMessage)
            ->subject($this->title)
            ->greeting('Halo '.$notifiable->name.'!')
            ->line($this->message)
            ->line('**Perihal:** '.$this->letter->perihal)
            ->line('**Nomor:** '.$ref)
            ->action('Lihat Surat', $this->url($notifiable))
            ->salutation('Terima kasih');
    }

    public function toWebPush(object $notifiable, mixed $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->title)
            ->icon(\App\Support\Branding::logoUrl())
            ->body($this->message)
            ->action('Buka', 'open_app')
            ->data(['url' => $this->url($notifiable), 'timestamp' => now()->timestamp]);
    }

    public function toN8n(object $notifiable): array
    {
        return [
            'type' => $this->type,
            'title' => $this->title,
            'message' => "Halo {$notifiable->name}, {$this->message} (Perihal: {$this->letter->perihal})",
            'url' => $this->url($notifiable),
        ];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type,
            'incoming_letter_id' => $this->letter->id,
            'title' => $this->title,
            'message' => $this->message,
            'actions' => [
                ['label' => 'Buka surat', 'url' => $this->url($notifiable)],
            ],
        ];
    }
}
