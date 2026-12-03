<?php

namespace App\Models;

use App\Casts\Json;
use App\Support\CertStudio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class IssuedCertificate extends Model
{
    protected $fillable = ['code', 'certificate_request_id', 'user_id', 'course_id', 'holder_name', 'course_title', 'issued_on', 'public_note', 'created_by', 'city', 'phone', 'gender', 'duration', 'lang', 'cert_type', 'template', 'holder_name_ar', 'id_number', 'birth_date', 'period', 'serial', 'kind', 'design_id'];

    protected $casts = ['issued_on' => 'date', 'revoked_at' => 'datetime', 'birth_date' => 'date', 'transcript' => Json::class];

    public function request()
    {
        return $this->belongsTo(CertificateRequest::class, 'certificate_request_id');
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function gradeReport()
    {
        return $this->hasOne(GradeReport::class)->latestOfMany();
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function kindLabel(): string
    {
        return CertStudio::KINDS[$this->kind] ?? 'شهادة';
    }

    public function isRevoked(): bool
    {
        return $this->status === 'revoked';
    }

    public function verifyUrl(): string
    {
        return route('verify.show', $this->code);
    }

    /** Code format per kind (Settings → واتساب والشهادات). */
    public static function codeFormat(string $kind = 'certificate'): array
    {
        $defaults = ['certificate' => ['prefix' => 'NB', 'format' => 'short'], 'diploma' => ['prefix' => 'DP', 'format' => 'year']];
        $kind = isset($defaults[$kind]) ? $kind : 'certificate';
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) \App\Support\Settings::get("code_prefix_$kind"))) ?: $defaults[$kind]['prefix'];
        $format = \App\Support\Settings::get("code_format_$kind");

        return ['prefix' => $prefix, 'format' => in_array($format, ['short', 'year', 'long'], true) ? $format : $defaults[$kind]['format']];
    }

    /** Example such as NB-XXXX-XXXX / DP-2026-XXXXXX (placeholder on the verify page). */
    public static function codeExample(string $kind = 'certificate'): string
    {
        ['prefix' => $p, 'format' => $f] = self::codeFormat($kind);

        return match ($f) {
            'year' => $p.'-'.now()->year.'-XXXXXX',
            'long' => $p.'-XXXX-XXXX-XXXX',
            default => $p.'-XXXX-XXXX',
        };
    }

    /**
     * Unambiguous code (no 0/O/1/I), with a different prefix and shape for certificates and
     * diplomas: NB-7KQ4-M2XP for a certificate, DP-2026-7KQ4M2 for a diploma (by default).
     */
    public static function generateCode(string $kind = 'certificate'): string
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        ['prefix' => $p, 'format' => $f] = self::codeFormat($kind);
        $rand = fn (int $n) => collect(range(1, $n))->map(fn () => $alphabet[random_int(0, strlen($alphabet) - 1)])->implode('');
        do {
            $code = match ($f) {
                'year' => $p.'-'.now()->year.'-'.$rand(6),
                'long' => $p.'-'.$rand(4).'-'.$rand(4).'-'.$rand(4),
                default => $p.'-'.$rand(4).'-'.$rand(4),
            };
        } while (static::where('code', $code)->exists());

        return $code;
    }

    public static function normalizeCode(string $code): string
    {
        return Str::upper(preg_replace('/[^A-Za-z0-9\-]/', '', trim($code)));
    }
}
