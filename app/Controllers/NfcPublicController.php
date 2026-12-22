<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Services\Nfc\NfcAnalytics;
use App\Services\Nfc\NfcProfiles;
use App\Services\Nfc\NfcSetup;
use App\Services\Qr\QrScans;

/**
 * Profil numérique public (URL écrite dans la puce NFC et imprimée en QR) : https://card.hocreative.shop/p/{identifiant}.
 * Aucun compte requis. Brouillon / suspendu / révoqué : aucune donnée personnelle affichée.
 */
final class NfcPublicController extends Controller
{
    private function load(string $token): ?array
    {
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'none'; frame-ancestors 'none'");
        if (!NfcSetup::tablesExist()) {
            return $this->gone(404);
        }
        if (!QrScans::allow('nfc_profile', (int) (\App\Core\Settings::get('nfc_profile_rate_limit') ?: 120))) {
            http_response_code(429);
            header('Retry-After: 60');
            exit('Trop de requêtes.');
        }
        $p = NfcProfiles::bySlug($token);
        if (!$p) {
            return $this->gone(404);
        }
        if ($p['status'] !== 'active') {
            return $this->gone($p['status'] === 'draft' ? 404 : 410, $p['status']);
        }
        return $p;
    }

    private function gone(int $code, string $status = 'missing'): never
    {
        http_response_code($code);
        header('Cache-Control: no-store');
        $this->view('nfc/public_gone', ['status' => $status, 'title' => t('nfc.pub.unavailable')], null);
        exit;
    }

    public function show(string $token): void
    {
        $p = $this->load($token);
        header('Cache-Control: no-cache');
        NfcAnalytics::record((int) $p['id'], 'visit');
        $this->view('nfc/public', ['p' => $p, 'preview' => false, 'title' => $p['full_name']], null);
    }

    public function vcard(string $token): void
    {
        $p = $this->load($token);
        if (!(int) $p['show_vcard']) {
            $this->gone(404);
        }
        NfcAnalytics::record((int) $p['id'], 'vcard');
        $name = preg_replace('/[^A-Za-z0-9_-]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $p['full_name']) ?: 'contact') ?: 'contact';
        header('Content-Type: text/vcard; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . trim($name, '-') . '.vcf"');
        header('Cache-Control: no-store');
        echo NfcProfiles::vcard($p);
    }

    /** Clic sur un bouton : enregistré puis redirection vers la cible calculée côté serveur (jamais une URL fournie par le visiteur). */
    public function go(string $token, int $id): void
    {
        $p = $this->load($token);
        foreach ($p['buttons'] as $b) {
            if ((int) $b['id'] === $id) {
                $target = self::target($p, $b);
                if ($target === null) {
                    break;
                }
                NfcAnalytics::record((int) $p['id'], 'click', $b['kind'], $id);
                if ($b['kind'] === 'vcard') {
                    $this->vcard($token);
                    return;
                }
                header('Cache-Control: no-store');
                header('Location: ' . $target, true, 302);
                exit;
            }
        }
        $this->gone(404);
    }

    public function media(string $token, string $kind): void
    {
        $p = $this->load($token);
        $path = NfcProfiles::mediaPath((int) ($kind === 'cover' ? $p['cover_media_id'] : $p['photo_media_id']));
        if (!$path) {
            $this->gone(404);
        }
        header('Content-Type: image/jpeg');
        header('Cache-Control: public, max-age=300');
        header('Content-Length: ' . filesize($path));
        readfile($path);
    }

    /** Cible d'un bouton à partir des coordonnées validées du profil. */
    public static function target(array $p, array $b): ?string
    {
        $first = static function (array $kinds) use ($p): ?string {
            foreach ($kinds as $k) {
                foreach ($p['contacts'] as $c) {
                    if ($c['kind'] === $k && $c['value'] !== '') {
                        return $c['value'];
                    }
                }
            }
            return null;
        };
        switch ($b['kind']) {
            case 'call':
                $v = $first(['mobile', 'phone', 'whatsapp']);
                return $v ? 'tel:' . preg_replace('/[^\d+]/', '', $v) : null;
            case 'whatsapp':
                $v = $first(['whatsapp', 'mobile']);
                return $v ? 'https://wa.me/' . preg_replace('/\D/', '', $v) : null;
            case 'email':
                $v = $first(['email']);
                return $v ? 'mailto:' . $v : null;
            case 'website':
                return $first(['website']);
            case 'map':
                $v = $first(['map']);
                if ($v) {
                    return $v;
                }
                $a = $first(['address']);
                return $a ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($a) : null;
            case 'vcard':
                return (int) $p['show_vcard'] ? 'vcard' : null;
            case 'custom':
                return $b['target'] && str_starts_with((string) $b['target'], 'https://') ? (string) $b['target'] : null;
        }
        return null;
    }
}
