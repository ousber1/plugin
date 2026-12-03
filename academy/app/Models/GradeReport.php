<?php

namespace App\Models;

use App\Casts\Json;
use Illuminate\Database\Eloquent\Model;

/** A transcript of marks (relevé de notes). Admin-only, never shown on the public site. */
class GradeReport extends Model
{
    protected $table = 'transcripts';

    protected $fillable = ['reference', 'issued_certificate_id', 'user_id', 'holder_name', 'specialty', 'data', 'average', 'issued_on', 'created_by'];

    protected $casts = ['data' => Json::class, 'average' => 'float', 'issued_on' => 'date'];

    public function certificate()
    {
        return $this->belongsTo(IssuedCertificate::class, 'issued_certificate_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** RN-2026-0001, RN-2026-0002… */
    public static function nextReference(): string
    {
        $prefix = 'RN-'.now()->year.'-';
        $last = static::where('reference', 'like', $prefix.'%')->orderByDesc('reference')->value('reference');
        $n = $last ? (int) substr($last, strlen($prefix)) + 1 : 1;
        do {
            $ref = $prefix.str_pad((string) $n++, 4, '0', STR_PAD_LEFT);
        } while (static::where('reference', $ref)->exists());

        return $ref;
    }
}
