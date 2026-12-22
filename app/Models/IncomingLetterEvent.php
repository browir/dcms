<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris timeline surat masuk. is_public = true berarti ikut tampil di portal
 * pengirim eksternal; catatan internal (mis. tanggapan direktur yang dirahasiakan) false.
 */
class IncomingLetterEvent extends Model
{
    protected $fillable = ['incoming_letter_id', 'actor_id', 'event', 'title', 'note', 'is_public'];

    protected $casts = [
        'is_public' => 'boolean',
    ];

    public function letter(): BelongsTo
    {
        return $this->belongsTo(IncomingLetter::class, 'incoming_letter_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
