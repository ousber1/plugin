<?php
declare(strict_types=1);

namespace App\Services\Proof;

use App\Core\Database;
use App\Services\BonDesigner\BonCompany;
use App\Services\BonDesigner\BonRenderer;
use App\Services\BonDesigner\Pdf\PdfWriter;

/**
 * Certificat d'accord (PDF A4) généré à partir de l'enregistrement d'accord, qui est immuable :
 * commande, épreuve, version, client, date et heure, méthode, déclaration acceptée (FR ou AR),
 * empreintes SHA-256 de chaque fichier et de la version, empreinte de l'enregistrement.
 * Réutilise le moteur PDF du Bon Designer (polices incorporées, arabe mis en forme).
 */
final class ProofCertificate
{
    private const W = 210.0;
    private const H = 297.0;
    private const K = 72 / 25.4;

    public static function pdf(int $approvalId): string
    {
        $db = Database::instance();
        $a = ProofService::approval($approvalId);
        if ($a['decision'] !== 'approved') {
            throw new \DomainException(t('cp.err.no_certificate'));
        }
        $p = $db->fetch('SELECT p.*, c.full_name AS customer_name, c.company_name, c.phone AS customer_phone, c.email AS customer_email, po.number AS production_number,
                so.number AS sales_order_number FROM client_proofs p JOIN customers c ON c.id = p.customer_id
                LEFT JOIN production_orders po ON po.id = p.production_order_id LEFT JOIN sales_orders so ON so.id = p.sales_order_id WHERE p.id = ?', [$a['proof_id']]);
        $files = ProofService::files((int) $a['version_id']);
        $company = BonCompany::profile();
        $pdf = new PdfWriter('Certificat ' . $a['certificate_no']);
        $pdf->producer = 'HO CREATIVE Client Proof Approval';
        $r = (new BonRenderer($pdf))->setPageHeight(self::H);
        $ctx = ['company' => $company];
        $brand = $company['brand'];
        $out = '';
        $rect = static function (float $x, float $y, float $w, float $h, string $fill) use (&$out, $r, $ctx): void {
            $out .= 'q ' . $r->color($fill, $ctx) . ' rg ' . PdfWriter::n($x * self::K) . ' ' . PdfWriter::n((self::H - $y - $h) * self::K) . ' '
                . PdfWriter::n($w * self::K) . ' ' . PdfWriter::n($h * self::K) . " re f Q\n";
        };
        $line = static function (float $x1, float $y, float $x2, string $color = '#d4d4d8') use (&$out, $r, $ctx): void {
            $out .= 'q ' . $r->color($color, $ctx) . ' RG 0.6 w ' . PdfWriter::n($x1 * self::K) . ' ' . PdfWriter::n((self::H - $y) * self::K) . ' m '
                . PdfWriter::n($x2 * self::K) . ' ' . PdfWriter::n((self::H - $y) * self::K) . " l S Q\n";
        };
        $text = static function (string $s, float $x, float $y, float $w, float $h, array $st) use (&$out, $r, $ctx): void {
            $out .= $r->textBox($s, $x, $y, $w, $h, $st + ['color' => '#18181b'], $ctx);
        };
        $height = static function (string $s, float $w, float $size, bool $bold = false, float $lh = 1.3) use ($r): float {
            return count($r->wrap($s, $bold ? 'sans-bold' : 'sans', $bold, $size, $w * self::K)) * $size * $lh / self::K;
        };

        // En-tête
        $rect(0, 0, self::W, 6, $brand);
        $y = 14;
        if ($company['logo_path'] && ($img = $pdf->image($company['logo_path']))) {
            [$name, $iw, $ih] = $img;
            $lh = 16;
            $lw = min(45, $lh * $iw / max(1, $ih));
            $lh = $lw * $ih / max(1, $iw);
            $out .= 'q ' . PdfWriter::n($lw * self::K) . ' 0 0 ' . PdfWriter::n($lh * self::K) . ' ' . PdfWriter::n(15 * self::K) . ' ' . PdfWriter::n((self::H - $y - $lh) * self::K) . ' cm /' . $name . " Do Q\n";
        }
        $text($company['name'] ?: 'HO CREATIVE', 70, $y, 125, 7, ['size' => 13, 'bold' => true, 'align' => 'right']);
        $addr = implode(' · ', array_filter([$company['address'], $company['city'], $company['phone'], $company['email']]));
        $text($addr, 70, $y + 7, 125, 10, ['size' => 7.5, 'align' => 'right', 'color' => '#52525b']);
        $legal = implode(' · ', array_filter(['ICE ' . $company['ice'], $company['rc'] ? 'RC ' . $company['rc'] : '', $company['if'] ? 'IF ' . $company['if'] : ''], static fn($v) => trim($v) !== 'ICE' && $v !== ''));
        if ($legal !== '') {
            $text($legal, 70, $y + 15, 125, 5, ['size' => 7, 'align' => 'right', 'color' => '#71717a']);
        }
        $y = 40;
        $line(15, $y, 195);
        $y += 6;
        $text('CERTIFICAT D\'APPROBATION DE MAQUETTE (BAT)', 15, $y, 180, 8, ['size' => 15, 'bold' => true, 'align' => 'center']);
        $text('شهادة الموافقة على التصميم قبل الطباعة', 15, $y + 8, 180, 7, ['size' => 11, 'align' => 'center', 'dir' => 'rtl', 'color' => '#3f3f46']);
        $text('N° ' . $a['certificate_no'], 15, $y + 16, 180, 6, ['size' => 10, 'bold' => true, 'align' => 'center', 'color' => $brand]);
        $y += 27;

        // Tableau des informations
        $customer = trim((string) ($p['company_name'] ?: $p['customer_name']));
        $rows = [
            ['Commande POS', implode(' / ', array_filter([$p['production_number'] ? 'OF ' . $p['production_number'] : '', $p['sales_order_number'] ? 'BC ' . $p['sales_order_number'] : ''])) ?: '—'],
            ['Épreuve', $p['number'] . ' — ' . $p['title']],
            ['Version approuvée', 'V' . $a['version_no'] . ' — ' . $a['version_label'] . ' (identifiant ' . $a['version_id'] . ')'],
            ['Client', $customer . ($p['customer_name'] && $p['company_name'] ? ' (' . $p['customer_name'] . ')' : '')],
            ['Approuvé par', $a['reviewer_name']],
            ['Contact', $a['reviewer_contact'] ?: (implode(' · ', array_filter([$p['customer_phone'], $p['customer_email']])) ?: '—')],
            ['Date et heure', date('d/m/Y à H:i:s', strtotime((string) $a['created_at'])) . ' (' . date_default_timezone_get() . ')'],
            ['Méthode', match ($a['method']) {
                'portal_otp' => 'Portail client sécurisé + code de vérification (OTP)',
                'staff_recorded' => 'Accord recueilli par l\'équipe (enregistré par un employé)',
                default => 'Portail client sécurisé (lien personnel)',
            }],
        ];
        if ($a['ip_address']) {
            $rows[] = ['Adresse IP', $a['ip_address']];
        }
        $rows[] = ['Empreinte de la version', $a['checksum']];
        foreach ($rows as [$k, $v]) {
            $h = max(6.2, $height((string) $v, 128, 8.5) + 2);
            $text($k, 15, $y + 1, 45, $h, ['size' => 8.5, 'color' => '#52525b']);
            $text((string) $v, 62, $y + 1, 133, $h, ['size' => 8.5, 'bold' => true, 'dir' => 'auto']);
            $y += $h;
            $line(15, $y, 195, '#e4e4e7');
        }
        $y += 6;

        // Déclaration acceptée
        $stmt = (string) $a['statement_text'];
        $isAr = $a['statement_lang'] === 'ar';
        $sh = $height($stmt, 168, 9.5, false, 1.45) + 12;
        $rect(15, $y, 180, $sh, '#f4f4f5');
        $rect(15, $y, 1.4, $sh, $brand);
        $text($isAr ? 'التصريح المقبول' : 'Déclaration acceptée par le client', 20, $y + 3, 170, 5, ['size' => 8, 'bold' => true, 'color' => '#52525b', 'dir' => $isAr ? 'rtl' : 'ltr', 'align' => $isAr ? 'right' : 'left']);
        $text($stmt, 20, $y + 9, 170, $sh - 10, ['size' => 9.5, 'lh' => 1.45, 'dir' => $isAr ? 'rtl' : 'ltr', 'align' => $isAr ? 'right' : 'left']);
        $y += $sh + 5;
        if ($a['comment']) {
            $ch = $height((string) $a['comment'], 175, 8.5) + 7;
            $text('Commentaire du client : ' . $a['comment'], 15, $y, 180, $ch, ['size' => 8.5, 'color' => '#3f3f46']);
            $y += $ch;
        }

        // Fichiers et vignette
        $text('Fichiers approuvés (empreintes SHA-256)', 15, $y, 180, 6, ['size' => 9.5, 'bold' => true]);
        $y += 7;
        $thumb = null;
        foreach ($files as $f) {
            if (!$thumb && $f['thumb_path']) {
                try {
                    $tp = ProofFiles::path((string) $f['thumb_path']);
                    $thumb = is_file($tp) ? $tp : null;
                } catch (\DomainException) {
                }
            }
        }
        $listW = $thumb ? 125 : 180;
        $startY = $y;
        foreach ($files as $i => $f) {
            if ($y > 262) {
                $text('… ' . (count($files) - $i) . ' autre(s) fichier(s)', 15, $y, $listW, 5, ['size' => 7.5]);
                $y += 5;
                break;
            }
            $meta = strtoupper((string) $f['file_type']) . ' · ' . number_format($f['size_bytes'] / 1048576, 2, ',', ' ') . ' Mo'
                . ($f['width_px'] ? ' · ' . $f['width_px'] . '×' . $f['height_px'] . ' px' : '') . ($f['page_count'] && $f['file_type'] === 'pdf' ? ' · ' . $f['page_count'] . ' page(s)' : '');
            $text(($i + 1) . '. ' . $f['original_name'] . ' — ' . $meta, 15, $y, $listW, 5, ['size' => 8, 'bold' => true, 'dir' => 'ltr']);
            $text($f['sha256'], 19, $y + 4.6, $listW, 4, ['size' => 6.8, 'font' => 'mono', 'color' => '#52525b']);
            $y += 10;
        }
        if ($thumb && ($img = $pdf->image($thumb))) {
            [$name, $iw, $ih] = $img;
            $bw = 50;
            $bh = 60;
            $k = min($bw / $iw, $bh / $ih);
            $tw = $iw * $k;
            $th = $ih * $k;
            $tx = 145 + ($bw - $tw) / 2;
            $rect(144, $startY - 1, 52, $th + 2, '#e4e4e7');
            $out .= 'q ' . PdfWriter::n($tw * self::K) . ' 0 0 ' . PdfWriter::n($th * self::K) . ' ' . PdfWriter::n($tx * self::K) . ' ' . PdfWriter::n((self::H - $startY - $th) * self::K) . ' cm /' . $name . " Do Q\n";
            $y = max($y, $startY + $th + 4);
        }

        // Pied : intégrité
        $fy = 268;
        $line(15, $fy, 195);
        $text('Empreinte de l\'enregistrement d\'accord : ' . $a['record_hash'], 15, $fy + 2, 180, 4, ['size' => 6.8, 'font' => 'mono', 'color' => '#52525b']);
        $text('Cet accord porte uniquement sur la version et les fichiers identifiés ci-dessus. Toute modification ultérieure de la maquette fait l\'objet d\'une nouvelle version et d\'un nouvel accord. '
            . 'L\'enregistrement est conservé dans un journal en ajout seul ; les empreintes permettent de vérifier que les fichiers n\'ont pas été modifiés.', 15, $fy + 7, 180, 12, ['size' => 7, 'color' => '#71717a', 'lh' => 1.35]);
        $text('Généré le ' . date('d/m/Y H:i') . ' · ' . ($company['name'] ?: 'HO CREATIVE'), 15, $fy + 20, 180, 4, ['size' => 6.5, 'color' => '#a1a1aa', 'align' => 'right']);

        $pdf->addPage(self::W * self::K, self::H * self::K, $out);
        return $pdf->output();
    }
}
