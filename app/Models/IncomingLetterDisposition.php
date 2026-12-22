<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu langkah disposisi surat masuk: sekre → direktur, direktur → PIC, atau terusan manual. */
class IncomingLetterDisposition extends Model
{
    public const TYPE_DIREKTUR = 'direktur';

    public const TYPE_PIC = 'pic';

    public const TYPE_TERUSAN = 'terusan';

    protected $fillable = [
        'incoming_letter_id', 'type', 'from_user_id', 'to_user_id', 'instruksi', 'due_date', 'read_at', 'completed_at',
    ];

    protected $casts = [
        'due_date' => 'date',
        'read_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function letter(): BelongsTo
    {
        return $this->belongsTo(IncomingLetter::class, 'incoming_letter_id');
    }

    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }
}
