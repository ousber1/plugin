<?php

namespace App\Support;

use App\Models\IssuedCertificate;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Design of the official (verifiable) certificate, edited in Admin › استوديو الشهادات.
 * Produces the JSON state consumed by public/js/cert-core.js for preview and PDF.
 */
class CertStudio
{
    public const TEMPLATES = ['diploma', 'ornate', 'academic', 'modern', 'elegant', 'zellige', 'playful', 'premium', 'pro', 'institution', 'event', 'geometric', 'photo', 'custom_land', 'custom_port'];

    public const TYPES = ['success', 'participation', 'appreciation', 'training', 'internship', 'work'];

    public const IMAGES = ['logo', 's1img', 's2img', 'stamp', 'bg', 'hdrimg'];

    /** Editable wording of the bilingual diploma template (French + Arabic). */
    public static function diplomaDefaults(): array
    {
        return [
            'kicker' => '', // empty = organisation name
            'title' => 'Diplôme de formation professionnelle',
            'titleAr' => 'دبلوم التكوين المهني',
            'intro' => 'Le bénéficiaire a suivi et achevé avec succès une formation professionnelle dispensée par notre établissement. Le présent document atteste du suivi et de l’achèvement de la formation, ainsi que des connaissances, compétences et aptitudes acquises dans son domaine de spécialisation, conformément au programme pédagogique de notre établissement.',
            'stmtFr' => 'Je soussigné, Directeur de l’établissement, certifie que la personne mentionnée ci-dessous a suivi avec succès la formation et qu’elle est qualifiée pour l’obtention du présent diplôme.',
            'stmtAr' => 'يشهد مدير المؤسسة بأن المستفيد(ة) المذكور(ة) أسفله قد تابع(ت) التكوين بنجاح وحصل(ت) على هذا الدبلوم.',
            'closing' => 'Après avoir satisfait aux différentes exigences pédagogiques et formatives prévues, le présent diplôme lui est délivré pour servir et valoir ce que de droit.',
            'noteAr' => '',
            'remark' => '',
            'sig1Ar' => 'توقيع المدير', 'sig1Fr' => 'SIGNATURE DU DIRECTEUR',
            'sig2Ar' => 'توقيع رئيس لجنة الامتحان', 'sig2Fr' => 'PRÉSIDENT DE LA COMMISSION D’EXAMEN',
        ];
    }

    public static function defaults(): array
    {
        $blankTexts = ['title1' => '', 'title2' => '', 'intro' => '', 'body' => ''];

        return [
            'template' => 'academic', 'type' => 'training', 'lang' => 'ar',
            'color' => '#3a2a9e', 'color2' => '#d99a0b', 'ink' => '#111827',
            'font' => 'default', 'nameStyle' => 'bold', 'prefix' => true, 'showLogo' => true, 'showNumber' => false,
            'qrPos' => 'foot', 'qrSize' => 96, 'showCode' => true, 'scale' => 100, 'padX' => 80, 'padY' => 70,
            'logo' => null, 'org' => [], 'orgDesc' => [], 'issueCity' => [],
            's1name' => '', 's1role' => [], 's1img' => null, 's2name' => '', 's2role' => [], 's2img' => null,
            'stamp' => null, 'bg' => null, 'hdrimg' => null,
            'texts' => ['ar' => $blankTexts, 'fr' => $blankTexts, 'en' => $blankTexts],
            'publicPdf' => false,
            'wm' => 8, // watermark opacity (%) for the diploma template
            'bi' => self::diplomaDefaults(),
        ];
    }

    public static function get(): array
    {
        $stored = Settings::get('cert_studio');
        $s = array_replace(self::defaults(), is_array($stored) ? $stored : []);
        $s['bi'] = array_replace(self::diplomaDefaults(), is_array($s['bi'] ?? null) ? $s['bi'] : []);

        return $s;
    }

    private static function pick($value, string $lang): string
    {
        if (! is_array($value)) {
            return (string) $value;
        }

        // Latin-script certificates never borrow Arabic text (and vice versa).
        $order = $lang === 'ar' ? ['ar'] : [$lang, $lang === 'fr' ? 'en' : 'fr'];
        foreach ($order as $l) {
            if (trim((string) ($value[$l] ?? '')) !== '') {
                return trim((string) $value[$l]);
            }
        }

        return '';
    }

    private static function url(?string $path): ?string
    {
        return $path ? Media::url($path) : null;
    }

    /** Design part of the renderer state. */
    public static function design(?array $s = null): array
    {
        $s ??= self::get();

        return [
            'color' => $s['color'], 'color2' => $s['color2'], 'ink' => $s['ink'], 'font' => $s['font'], 'nameStyle' => $s['nameStyle'],
            'prefix' => (bool) $s['prefix'], 'showLogo' => (bool) $s['showLogo'], 'showNumber' => (bool) $s['showNumber'],
            'qrPos' => $s['qrPos'], 'qrSize' => (int) $s['qrSize'], 'showCode' => (bool) $s['showCode'], 'scale' => (int) $s['scale'],
            'padX' => (int) $s['padX'], 'padY' => (int) $s['padY'], 'bg' => self::url($s['bg']),
            'wm' => (int) ($s['wm'] ?? 8), 'hdrimg' => self::url($s['hdrimg'] ?? null),
        ];
    }

    /** Organisation/signature data shared by every certificate, in one language. */
    public static function common(string $lang, ?array $s = null): array
    {
        $s ??= self::get();
        $t = $s['texts'][$lang] ?? [];

        return [
            'logo' => self::url($s['logo'] ?: Settings::get('logo_path')) ?? asset('favicon.svg'),
            'org' => self::pick($s['org'], $lang) ?: Settings::tr('site_name', $lang),
            'orgDesc' => self::pick($s['orgDesc'], $lang),
            'city' => self::pick($s['issueCity'], $lang),
            's1name' => (string) $s['s1name'], 's1role' => self::pick($s['s1role'], $lang), 's1img' => self::url($s['s1img']),
            's2name' => (string) $s['s2name'], 's2role' => self::pick($s['s2role'], $lang), 's2img' => self::url($s['s2img']),
            'stamp' => self::url($s['stamp']),
            'bi' => array_merge($s['bi'], ['kicker' => trim((string) $s['bi']['kicker']) ?: (self::pick($s['org'], 'fr') ?: Settings::tr('site_name', 'fr'))]),
            'title1' => (string) ($t['title1'] ?? ''), 'title2' => (string) ($t['title2'] ?? ''),
            'intro' => (string) ($t['intro'] ?? ''), 'body' => (string) ($t['body'] ?? ''),
        ];
    }

    public static function qrSvg(string $url): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(240, 1), new SvgImageBackEnd)))->writeString($url);

        return preg_replace('/^<\?xml[^>]*>\s*/', '', $svg);
    }

    /** Full renderer state for one issued certificate. */
    public static function state(IssuedCertificate $c, ?array $s = null): array
    {
        $s ??= self::get();
        $lang = in_array($c->lang, ['ar', 'fr', 'en'], true) ? $c->lang : $s['lang'];
        $template = in_array($c->template, self::TEMPLATES, true) ? $c->template : $s['template'];

        return [
            'lang' => $lang,
            'type' => in_array($c->cert_type, self::TYPES, true) ? $c->cert_type : $s['type'],
            'template' => $template,
            'design' => self::design($s),
            'data' => self::common($lang, $s) + [
                'name' => $c->holder_name, 'gender' => $c->gender ?: 'm', 'course' => $c->course_title,
                'duration' => (string) $c->duration, 'date' => $c->issued_on->format('Y-m-d'),
                'number' => $c->serial ?: $c->code, 'code' => $c->code,
                'nameAr' => (string) $c->holder_name_ar, 'idNumber' => (string) $c->id_number,
                'birth' => $c->birth_date?->format('d/m/Y') ?? '', 'period' => (string) $c->period,
                'qr' => self::qrSvg($c->verifyUrl()), 'verifyHost' => parse_url(url('/'), PHP_URL_HOST),
            ],
            'revoked' => $c->isRevoked(),
            'file' => 'certificate-'.$c->code,
        ];
    }

    /** Sample state for the studio preview. */
    public static function sample(string $lang, ?array $s = null): array
    {
        $s ??= self::get();
        $names = ['ar' => ['ياسين بنعلي', 'تطوير الويب المتكامل', '120 ساعة'], 'fr' => ['Yassine Benali', 'Développement web full-stack', '120 heures'], 'en' => ['Yassine Benali', 'Full-Stack Web Development', '120 hours']];
        [$name, $course, $dur] = $names[$lang];

        return [
            'lang' => $lang, 'type' => $s['type'], 'template' => $s['template'], 'design' => self::design($s),
            'data' => self::common($lang, $s) + [
                'name' => $name, 'gender' => 'm', 'course' => $course, 'duration' => $dur, 'date' => now()->format('Y-m-d'),
                'number' => '20235709', 'code' => 'NB-7KQ4-M2XP',
                'nameAr' => 'ياسين بنعلي', 'idNumber' => 'AB123456', 'birth' => '22/09/1999', 'period' => '2024/2026',
                'qr' => self::qrSvg(route('verify.show', 'NB-7KQ4-M2XP')), 'verifyHost' => parse_url(url('/'), PHP_URL_HOST),
            ],
        ];
    }
}
