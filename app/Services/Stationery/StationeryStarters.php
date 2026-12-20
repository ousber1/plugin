<?php
declare(strict_types=1);

namespace App\Services\Stationery;

/**
 * Modèles de départ (format marocain courant : ICE / IF / RC / Patente en pied de page).
 * Ce sont des mises en page vierges remplies par les champs du profil client : aucun cachet, aucune signature,
 * aucun logo officiel, aucune mention d'agrément administratif n'est fourni par le système.
 * Les modèles médicaux ne contiennent ni diagnostic ni prescription : seulement des zones à remplir à la main.
 */
final class StationeryStarters
{
    private static int $seq = 0;

    private static function id(): string
    {
        return 's' . (++self::$seq) . bin2hex(random_bytes(2));
    }

    private static function text(float $x, float $y, float $w, float $h, string $t, array $st = []): array
    {
        return ['id' => self::id(), 'type' => 'text', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'rot' => 0, 'props' => ['text' => $t] + $st + ['size' => 9, 'color' => '#222222']];
    }

    private static function rect(float $x, float $y, float $w, float $h, array $p): array
    {
        return ['id' => self::id(), 'type' => 'rect', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'rot' => 0, 'props' => $p];
    }

    private static function line(float $x, float $y, float $w, array $p = []): array
    {
        return ['id' => self::id(), 'type' => 'line', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => 1, 'rot' => 0, 'props' => $p + ['stroke' => '#9aa0a6', 'stroke_w' => 0.25, 'orient' => 'h']];
    }

    private static function logo(float $x, float $y, float $w, float $h, string $align = 'left'): array
    {
        return ['id' => self::id(), 'type' => 'image', 'name' => 'Logo', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'rot' => 0, 'props' => ['src' => 'logo', 'fit' => 'contain', 'align' => $align]];
    }

    private static function qr(float $x, float $y, float $s, string $c = '{{qr_code}}'): array
    {
        return ['id' => self::id(), 'type' => 'qrcode', 'x' => $x, 'y' => $y, 'w' => $s, 'h' => $s, 'rot' => 0, 'props' => ['content' => $c, 'color' => '#000000']];
    }

    /** En-tête : logo, raison sociale (FR + AR), activité, coordonnées. Retourne [éléments, hauteur utilisée]. */
    private static function header(float $w, float $m, bool $ar, string $style): array
    {
        $els = [];
        $lh = min(28.0, $w * 0.13);
        if ($style === 'band') {
            $els[] = self::rect(-3, -3, $w + 6, $lh + 9, ['fill' => 'brand']);
            $els[] = self::logo($m, $m - 1, $lh, $lh - 2);
            $els[] = self::text($m + $lh + 4, $m, $w - 2 * $m - $lh - 4, 8, '{{company_name}}', ['size' => min(18, $w / 11), 'bold' => true, 'color' => '#ffffff', 'fit' => true]);
            $els[] = self::text($m + $lh + 4, $m + 8.5, $w - 2 * $m - $lh - 4, 5, '{{company_activity}}', ['size' => 8.5, 'color' => '#ffffff']);
            if ($ar) {
                $els[] = self::text($m + $lh + 4, $m + 14, $w - 2 * $m - $lh - 4, 6, '{{company_name_ar}}', ['size' => 10, 'bold' => true, 'color' => '#ffffff', 'align' => 'right', 'dir' => 'rtl']);
            }
            return [$els, $lh + 10];
        }
        $els[] = self::logo($m, $m, $lh, $lh - 4);
        $els[] = self::text($m + $lh + 4, $m, $w - 2 * $m - $lh - 4, 8, '{{company_name}}', ['size' => min(17, $w / 11), 'bold' => true, 'color' => 'brand', 'fit' => true]);
        $els[] = self::text($m + $lh + 4, $m + 8.5, $w - 2 * $m - $lh - 4, 5, '{{company_activity}}', ['size' => 8.5, 'color' => '#555555']);
        $els[] = self::text($m + $lh + 4, $m + 14, $w - 2 * $m - $lh - 4, 9, "{{company_address}} — {{company_city}}\nTél. {{company_phone}} · {{company_email}}", ['size' => 7.5, 'color' => '#444444', 'lh' => 1.25]);
        if ($ar) {
            $els[] = self::text($m, $m + $lh - 2, $w - 2 * $m, 6, '{{company_name_ar}}', ['size' => 10, 'bold' => true, 'color' => 'brand', 'align' => 'right', 'dir' => 'rtl']);
        }
        $els[] = self::rect($m, $m + $lh + ($ar ? 5 : 1), $w - 2 * $m, 0.8, ['fill' => 'brand2']);
        return [$els, $lh + ($ar ? 7 : 3)];
    }

    /** Pied de page : mentions légales marocaines (renseignées par le profil, vides sinon). */
    private static function footer(float $w, float $h, float $m): array
    {
        return [
            self::line($m, $h - $m - 9, $w - 2 * $m, ['stroke' => 'brand', 'stroke_w' => 0.4]),
            self::text($m, $h - $m - 7.5, $w - 2 * $m, 8, "{{company_address}} — {{company_city}} · Tél. {{company_phone}} · {{company_website}}\nICE : {{company_ice}} · IF : {{company_if}} · RC : {{company_rc}} · Patente : {{company_patente}}",
                ['size' => 6.5, 'align' => 'center', 'color' => '#555555', 'lh' => 1.3]),
        ];
    }

    private static function partyBlock(float $x, float $y, float $w, string $title): array
    {
        return [
            self::rect($x, $y, $w, 20, ['stroke' => '#c4c8cf', 'stroke_w' => 0.25, 'radius' => 1.5]),
            self::text($x + 2, $y + 1.5, $w - 4, 5, $title, ['size' => 7.5, 'bold' => true, 'color' => 'brand', 'upper' => true]),
            self::line($x + 2, $y + 9, $w - 4, ['dash' => 'dotted']),
            self::line($x + 2, $y + 14, $w - 4, ['dash' => 'dotted']),
            self::line($x + 2, $y + 19, $w - 4, ['dash' => 'dotted']),
        ];
    }

    private static function table(float $x, float $y, float $w, int $rows, array $cols, float $rowH = 7): array
    {
        return ['id' => self::id(), 'type' => 'table', 'name' => 'Tableau', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => 7 + $rows * $rowH, 'rot' => 0,
            'props' => ['columns' => array_map(static fn($c) => ['label' => $c[0], 'w' => $c[1], 'align' => $c[2] ?? 'left'], $cols), 'rows' => $rows, 'row_h' => $rowH,
                'header_h' => 7, 'size' => 8, 'header_bg' => 'brand', 'header_color' => '#ffffff', 'border' => '#8a9099', 'stripe' => '#f4f6f9']];
    }

    /** Titre + numéro + date (bloc document). */
    private static function docTitle(float $w, float $m, float $y, string $title, string $titleAr, bool $numbered): array
    {
        $bw = min(58, $w * 0.36);
        $bx = $w - $m - $bw;
        $els = [self::text($m, $y, $bx - $m - 3, 9, $title, ['size' => min(15, $w / 11), 'bold' => true, 'color' => 'brand', 'upper' => true, 'fit' => true])];
        if ($titleAr !== '') {
            $els[] = self::text($m, $y + 8.5, $bx - $m - 3, 6, $titleAr, ['size' => 10, 'bold' => true, 'color' => '#555555', 'dir' => 'rtl', 'align' => 'left']);
        }
        $els[] = self::rect($bx, $y, $bw, 14, ['stroke' => 'brand', 'stroke_w' => 0.35, 'radius' => 1.5]);
        $els[] = self::text($bx + 2, $y + 1.2, $bw - 4, 5.5, $numbered ? 'N° {{document_number}}' : 'N° ……………', ['size' => 10, 'bold' => true, 'color' => '#c0392b']);
        $els[] = self::text($bx + 2, $y + 7.5, $bw - 4, 5, 'Date : ……… / ……… / ………', ['size' => 8]);
        return $els;
    }

    private static function signatures(float $w, float $m, float $y, array $labels): array
    {
        $els = [];
        $n = count($labels);
        $gap = 6;
        $bw = ($w - 2 * $m - ($n - 1) * $gap) / $n;
        foreach ($labels as $i => $l) {
            $x = $m + $i * ($bw + $gap);
            $els[] = self::rect($x, $y, $bw, 20, ['stroke' => '#c4c8cf', 'stroke_w' => 0.25, 'radius' => 1.5, 'dash' => 'dashed']);
            $els[] = self::text($x + 2, $y + 1.5, $bw - 4, 5, $l, ['size' => 7, 'color' => '#666666']);
        }
        return $els;
    }

    /**
     * Mise en page de départ d'un type. $style : classic | band ; $ar : en-tête bilingue.
     */
    public static function layout(array $type, string $style = 'classic', bool $ar = false): array
    {
        $w = (float) $type['width_mm'];
        $h = (float) $type['height_mm'];
        $sides = (int) $type['sides'];
        $code = (string) $type['code'];
        $m = max(5.0, min(12.0, $w * 0.05));
        $L = StationeryLayout::blank($w, $h, $sides);
        $L['page']['format'] = isset(StationeryCatalog::FORMATS[$type['page_format']]) ? $type['page_format'] : 'custom';
        $L['page']['safe'] = $m >= 8 ? 5.0 : 3.0;
        $title = (string) $type['name'];
        $titleAr = $ar ? (string) ($type['name_ar'] ?? '') : '';
        $num = (int) $type['is_numbered'] === 1;
        $front = [];
        $back = [];

        if (in_array($code, ['business_card', 'appointment_card'], true)) {
            $front[] = self::rect(-3, -3, $w * 0.38 + 3, $h + 6, ['fill' => 'brand']);
            $front[] = self::logo(4, $h / 2 - 12, $w * 0.38 - 8, 24, 'center');
            $front[] = self::text($w * 0.38 + 4, 10, $w * 0.62 - 8, 8, '{{company_name}}', ['size' => 11, 'bold' => true, 'color' => 'brand', 'fit' => true]);
            $front[] = self::text($w * 0.38 + 4, 18, $w * 0.62 - 8, 5, $code === 'appointment_card' ? '{{medical_title}} — {{medical_specialty}}' : '{{authorized_contact}}', ['size' => 7.5, 'color' => '#555555']);
            $front[] = self::text($w * 0.38 + 4, 27, $w * 0.62 - 8, 18, "{{company_phone}}\n{{company_email}}\n{{company_address}}, {{company_city}}", ['size' => 6.8, 'lh' => 1.35, 'color' => '#333333']);
            if ($code === 'appointment_card') {
                $back[] = self::text(5, 5, $w - 10, 6, 'Rendez-vous / موعد', ['size' => 9, 'bold' => true, 'color' => 'brand', 'align' => 'center']);
                foreach ([0, 1, 2, 3] as $i) {
                    $back[] = self::text(6, 14 + $i * 9, 22, 5, 'Le ……/……', ['size' => 7]);
                    $back[] = self::text(30, 14 + $i * 9, $w - 36, 5, 'à ……h……', ['size' => 7]);
                    $back[] = self::line(6, 19 + $i * 9, $w - 12, ['dash' => 'dotted']);
                }
            } else {
                $back[] = self::rect(-3, -3, $w + 6, $h + 6, ['fill' => 'brand']);
                $back[] = self::qr($w / 2 - 13, $h / 2 - 16, 26);
                $back[] = self::text(5, $h / 2 + 12, $w - 10, 6, '{{company_website}}', ['size' => 7.5, 'color' => '#ffffff', 'align' => 'center']);
            }
        } elseif (in_array($code, ['envelope_dl', 'envelope_c5', 'envelope_c4'], true)) {
            $front[] = self::logo(8, 8, 30, 16);
            $front[] = self::text(42, 8, $w * 0.45, 7, '{{company_name}}', ['size' => 10, 'bold' => true, 'color' => 'brand']);
            $front[] = self::text(42, 15, $w * 0.45, 10, "{{company_address}}\n{{company_city}} — {{company_phone}}", ['size' => 7, 'color' => '#444444', 'lh' => 1.3]);
            $front[] = self::rect($w - 10 - min(95, $w * 0.45), $h - 10 - min(40, $h * 0.38), min(95, $w * 0.45), min(40, $h * 0.38), ['stroke' => '#d0d4da', 'stroke_w' => 0.2, 'radius' => 2, 'dash' => 'dashed']);
            $front[] = self::rect(-3, $h - 4, $w + 6, 7, ['fill' => 'brand']);
        } elseif ($code === 'folder') {
            $front[] = self::rect($w / 2, -3, $w / 2 + 3, $h + 6, ['fill' => 'brand']);
            $front[] = self::logo($w * 0.75 - 35, $h * 0.3, 70, 40, 'center');
            $front[] = self::text($w / 2 + 10, $h * 0.3 + 45, $w / 2 - 20, 10, '{{company_name}}', ['size' => 18, 'bold' => true, 'color' => '#ffffff', 'align' => 'center']);
            $front[] = self::text($w / 2 + 10, $h * 0.3 + 57, $w / 2 - 20, 6, '{{company_activity}}', ['size' => 9, 'color' => '#ffffff', 'align' => 'center']);
            $front[] = self::text($w / 2 + 10, $h - 25, $w / 2 - 20, 12, "{{company_phone}} · {{company_email}}\n{{company_website}}", ['size' => 8, 'color' => '#ffffff', 'align' => 'center', 'lh' => 1.4]);
            $front[] = self::line($w / 2, 0, 1, ['orient' => 'v', 'stroke' => '#cccccc', 'dash' => 'dashed']);
        } else {
            [$hd, $hh] = self::header($w, $m, $ar, $style);
            $front = $hd;
            $y = $m + $hh + 4;
            $foot = self::footer($w, $h, $m);
            $bottom = $h - $m - 11;
            if (in_array($code, ['letterhead', 'letter_paper', 'medical_letterhead', 'lab_document', 'accounting_doc', 'admin_form'], true)) {
                if ($code === 'medical_letterhead' || $code === 'lab_document') {
                    $front[] = self::text($m, $y, $w - 2 * $m, 12, "{{medical_title}}\n{{medical_specialty}} — N° d'inscription : {{medical_registration}}", ['size' => 8.5, 'bold' => true, 'color' => '#333333', 'lh' => 1.3]);
                }
                if ($code === 'admin_form') {
                    $front[] = self::text($m, $y, $w - 2 * $m, 9, 'FORMULAIRE', ['size' => 14, 'bold' => true, 'color' => 'brand', 'align' => 'center']);
                    for ($i = 0; $i < 10; $i++) {
                        $front[] = self::text($m, $y + 16 + $i * 14, 50, 6, 'Champ ' . ($i + 1) . ' :', ['size' => 8.5, 'bold' => true]);
                        $front[] = self::line($m + 50, $y + 22 + $i * 14, $w - 2 * $m - 50, ['dash' => 'dotted']);
                    }
                }
            } elseif ($code === 'prescription') {
                $front[] = self::text($m, $y, $w - 2 * $m, 12, "{{medical_title}}\n{{medical_specialty}}", ['size' => 9.5, 'bold' => true, 'color' => 'brand', 'lh' => 1.25]);
                $front[] = self::text($m, $y + 12, $w - 2 * $m, 5, "N° d'inscription à l'Ordre : {{medical_registration}}", ['size' => 7.5, 'color' => '#555555']);
                $front[] = self::text($m, $y + 20, $w - 2 * $m, 5, 'Nom du patient : …………………………………………   Date : ……/……/………', ['size' => 8.5]);
                $front[] = self::text($m, $y + 28, $w - 2 * $m, 8, 'ORDONNANCE  —  وصفة طبية', ['size' => 12, 'bold' => true, 'color' => 'brand', 'align' => 'center']);
                $front[] = self::rect($w - $m - 48, $bottom - 30, 48, 26, ['stroke' => '#c4c8cf', 'stroke_w' => 0.25, 'dash' => 'dashed', 'radius' => 1.5]);
                $front[] = self::text($w - $m - 46, $bottom - 28.5, 44, 5, 'Cachet et signature du praticien', ['size' => 6.5, 'color' => '#777777']);
            } elseif (in_array($code, ['consultation_sheet', 'care_sheet', 'patient_file', 'supplier_sheet', 'customer_sheet', 'stock_sheet', 'lab_request'], true)) {
                $front = array_merge($front, self::docTitle($w, $m, $y, $title, $titleAr, false));
                $y += 20;
                if (in_array($code, ['consultation_sheet', 'care_sheet', 'patient_file', 'lab_request'], true)) {
                    $front = array_merge($front, self::partyBlock($m, $y, $w - 2 * $m, 'Patient — Nom, date de naissance, téléphone'));
                    $y += 24;
                    $cols = $code === 'lab_request' ? [['Analyse demandée', 70], ['Urgent', 15, 'center'], ['Observation', 45]]
                        : [['Date', 22, 'center'], ['Observations / soins', 78], ['Visa', 20, 'center']];
                } elseif ($code === 'stock_sheet') {
                    $front = array_merge($front, self::partyBlock($m, $y, $w - 2 * $m, 'Article — référence, désignation, emplacement'));
                    $y += 24;
                    $cols = [['Date', 18, 'center'], ['Libellé', 42], ['Entrée', 14, 'right'], ['Sortie', 14, 'right'], ['Stock', 14, 'right'], ['Visa', 12, 'center']];
                } else {
                    $front = array_merge($front, self::partyBlock($m, $y, $w - 2 * $m, $code === 'supplier_sheet' ? 'Fournisseur — raison sociale, ICE, contact' : 'Client — raison sociale, ICE, contact'));
                    $y += 24;
                    $cols = [['Date', 20, 'center'], ['Document', 30], ['Objet', 40], ['Montant', 20, 'right']];
                }
                $rows = max(4, (int) floor(($bottom - $y - 12) / 7));
                $front[] = self::table($m, $y, $w - 2 * $m, $rows, $cols);
                if ($code === 'lab_request') {
                    $front[] = self::rect($w - $m - 48, $bottom - 26, 48, 22, ['stroke' => '#c4c8cf', 'stroke_w' => 0.25, 'dash' => 'dashed', 'radius' => 1.5]);
                    $front[] = self::text($w - $m - 46, $bottom - 24.5, 44, 5, 'Cachet et signature du praticien', ['size' => 6.5, 'color' => '#777777']);
                }
            } elseif (in_array($code, ['payment_receipt', 'cash_voucher', 'acc_cash_voucher', 'receipt', 'carnet_receipts', 'carnet_cash', 'carnet_tickets', 'carnet_numbered', 'carnet_stub'], true)) {
                $stub = $code === 'carnet_stub';
                $sx = $stub ? 55.0 : 0.0;
                if ($stub) {
                    $front = [self::text(4, 6, 46, 6, 'Souche', ['size' => 9, 'bold' => true, 'color' => 'brand']), self::text(4, 13, 46, 6, 'N° {{document_number}}', ['size' => 9, 'bold' => true, 'color' => '#c0392b']),
                        self::text(4, 22, 46, 40, "Date : ……/……/……\nNom : ……………………\nMontant : …………… DH\nObjet : ……………………", ['size' => 7.5, 'lh' => 1.7]),
                        self::line($sx, 0, 1, ['orient' => 'v', 'dash' => 'dashed', 'stroke' => '#888888']),
                        self::logo($sx + 5, 5, 26, 14), self::text($sx + 34, 5, $w - $sx - 40, 7, '{{company_name}}', ['size' => 10, 'bold' => true, 'color' => 'brand'])];
                    $y = 22;
                } elseif ($h < 80) {
                    $front = [self::logo(4, 4, 22, 12), self::text(28, 4, $w - 32, 6, '{{company_name}}', ['size' => 9, 'bold' => true, 'color' => 'brand'])];
                    $y = 18;
                }
                $front[] = self::text($sx + $m, $y, ($w - $sx) * 0.55, 8, $code === 'carnet_tickets' ? 'TICKET' : mb_strtoupper(str_replace(' (comptabilité)', '', $title)), ['size' => min(13, $w / 9), 'bold' => true, 'color' => 'brand']);
                $front[] = self::text($w - $m - 40, $y, 40, 7, 'N° {{document_number}}', ['size' => 10, 'bold' => true, 'color' => '#c0392b', 'align' => 'right']);
                $lines = $code === 'carnet_tickets' ? ['Date : ……/……/……', 'Valeur : …………………… DH'] : ['Reçu de M. / Mme : ……………………………………', 'La somme de : ……………………………………… DH', 'En lettres : ……………………………………………', 'Objet : ……………………………………………………', 'Mode : □ Espèces  □ Chèque  □ Virement'];
                foreach ($lines as $i => $t) {
                    $front[] = self::text($sx + $m, $y + 11 + $i * 8, $w - $sx - 2 * $m, 6, $t, ['size' => 8]);
                }
                $front[] = self::text($sx + $m, $y + 13 + count($lines) * 8, ($w - $sx) / 2, 5, '{{copy_label}}', ['size' => 7, 'italic' => true, 'color' => '#888888']);
                if ($h >= 80 && !$stub) {
                    $front = array_merge($front, self::signatures($w, $m, min($bottom - 22, $y + 18 + count($lines) * 8), ['Signature']));
                    $front = array_merge($front, $foot);
                }
            } else {
                // Documents commerciaux : facture, devis, BC, BL, bons d'entrée / sortie / réception, carnets de bons
                $front = array_merge($front, self::docTitle($w, $m, $y, $title, $titleAr, $num));
                $y += 20;
                $half = ($w - 2 * $m - 4) / 2;
                $front = array_merge($front, self::partyBlock($m, $y, $half, in_array($code, ['entry_voucher', 'acc_receiving', 'receiving_note'], true) ? 'Fournisseur' : 'Client'));
                $front = array_merge($front, self::partyBlock($m + $half + 4, $y, $half, $code === 'exit_voucher' ? 'Destination / service' : 'Référence / livraison'));
                $y += 24;
                $sigH = 24;
                $rows = max(3, (int) floor(($bottom - $y - $sigH - 9) / 7));
                $cols = in_array($code, ['delivery_note', 'acc_delivery', 'carnet_delivery', 'entry_voucher', 'exit_voucher', 'acc_receiving', 'receiving_note'], true)
                    ? [['Réf.', 18], ['Désignation', 62], ['Qté', 15, 'center'], ['Observation', 25]]
                    : [['Désignation', 60], ['Qté', 14, 'center'], ['P.U. HT', 22, 'right'], ['Montant HT', 24, 'right']];
                $front[] = self::table($m, $y, $w - 2 * $m, $rows, $cols);
                $y += 7 + $rows * 7 + 2;
                $front[] = self::text($m, $y, $w * 0.5, 5, '{{copy_label}}', ['size' => 7, 'italic' => true, 'color' => '#888888']);
                $front = array_merge($front, self::signatures($w, $m, $bottom - $sigH + 2, in_array($code, ['invoice', 'quote'], true) ? ['Cachet et signature', 'Bon pour accord du client'] : ['Signature émetteur', 'Signature réception']));
                $front = array_merge($front, $foot);
                if (in_array($code, ['invoice', 'quote'], true)) {
                    $front[] = self::qr($w - $m - 16, $m + 1, 15, '{{qr_code}}');
                }
            }
            if (!in_array($code, ['payment_receipt', 'cash_voucher', 'acc_cash_voucher', 'receipt', 'carnet_receipts', 'carnet_cash', 'carnet_tickets', 'carnet_numbered', 'carnet_stub', 'invoice', 'quote', 'purchase_order', 'delivery_note', 'receiving_note', 'entry_voucher', 'exit_voucher', 'acc_receiving', 'acc_delivery', 'invoice_book', 'carnet_vouchers', 'carnet_orders', 'carnet_delivery', 'carnet_ncr', 'carnet_carbonless'], true)) {
                $front = array_merge($front, $foot);
            }
            if ($sides === 2) {
                $back[] = self::text($m, $m, $w - 2 * $m, 8, 'Suite / Notes', ['size' => 11, 'bold' => true, 'color' => 'brand']);
                for ($i = 0; $i * 8 + 24 < $h - $m - 12; $i++) {
                    $back[] = self::line($m, $m + 16 + $i * 8, $w - 2 * $m, ['dash' => 'dotted']);
                }
                $back = array_merge($back, self::footer($w, $h, $m));
            }
        }
        $L['pages'][0]['elements'] = $front;
        if ($sides === 2) {
            $L['pages'][1]['elements'] = $back;
        }
        $L['qr_content'] = in_array($code, ['invoice', 'quote'], true) ? '{{document_number}}' : '{{company_website}}';
        return StationeryLayout::normalize($L);
    }

    /** Variantes sectorielles : [type, secteur, nom, style, bilingue]. */
    public const SECTOR_VARIANTS = [
        ['purchase_order', 'sector_restaurant', 'Bon de commande — Restaurant', 'band', true],
        ['receipt', 'sector_restaurant', 'Ticket de caisse — Café', 'classic', false],
        ['invoice', 'sector_hotel', 'Facture hôtel', 'band', true],
        ['letterhead', 'sector_hotel', 'En-tête hôtel', 'band', true],
        ['payment_receipt', 'sector_school', 'Reçu de scolarité', 'classic', true],
        ['letterhead', 'sector_school', 'En-tête établissement scolaire', 'classic', true],
        ['delivery_note', 'sector_construction', 'Bon de livraison chantier', 'classic', false],
        ['quote', 'sector_construction', 'Devis travaux', 'band', false],
        ['delivery_note', 'sector_transport', 'Bon de livraison transport', 'band', false],
        ['letterhead', 'sector_legal', 'En-tête cabinet', 'classic', true],
        ['invoice', 'sector_legal', 'Note d\'honoraires', 'classic', false],
        ['invoice', 'sector_retail', 'Facture magasin', 'band', false],
        ['business_card', 'sector_beauty', 'Carte salon de beauté', 'classic', false],
        ['carnet_tickets', 'sector_beauty', 'Carnet de bons cadeaux salon', 'classic', false],
        ['letterhead', 'sector_realestate', 'En-tête agence immobilière', 'band', false],
        ['receipt', 'sector_association', 'Reçu de cotisation', 'classic', true],
        ['business_card', 'sector_reseller', 'Carte revendeur', 'classic', false],
        ['prescription', 'sector_health', 'Ordonnance cabinet', 'classic', true],
        ['lab_request', 'sector_health', 'Demande d\'analyses laboratoire', 'classic', false],
    ];
}
