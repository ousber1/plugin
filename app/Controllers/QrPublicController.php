<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Services\Qr\QrAssets;
use App\Services\Qr\QrScans;

/**
 * Points d'entrée publics des QR dynamiques : /q/{code} (redirection contrôlée, mot de passe, états) et
 * /qr/f/{token} (document PDF hébergé). Aucune donnée interne n'est affichée ; limite de débit par adresse.
 */
final class QrPublicController extends Controller
{
    private const SESSION_KEY = 'qr_unlocked';

    private function headers(): void
    {
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store, max-age=0');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
    }

    private function unlocked(string $code): bool
    {
        $until = (int) ($_SESSION[self::SESSION_KEY][$code] ?? 0);
        return $until > time();
    }

    public function go(string|int $code): void
    {
        $code = (string) $code;
        $this->headers();
        $r = QrScans::handle($code, $this->unlocked($code) ? true : null);
        $this->respond($code, $r);
    }

    public function unlock(string|int $code): void
    {
        $code = (string) $code;
        $this->headers();
        $ok = QrScans::checkPassword($code, Request::string('password'));
        if ($ok) {
            $_SESSION[self::SESSION_KEY][$code] = time() + 1800;
        }
        $this->respond($code, QrScans::handle($code, $ok));
    }

    private function respond(string $code, array $r): never
    {
        if ($r['state'] === 'redirect' && $r['url']) {
            header('Location: ' . $r['url'], true, 302);
            exit;
        }
        http_response_code(match ($r['state']) {
            'not_found' => 404,
            'rate_limited' => 429,
            'expired', 'inactive' => 410,
            'password' => $r['failed'] ?? false ? 401 : 200,
            default => 200,
        });
        if ($r['state'] === 'rate_limited') {
            header('Retry-After: 60');
        }
        $this->view('qr/public', ['title' => t('qr.pub.title.' . $r['state']), 'state' => $r['state'], 'failed' => (bool) ($r['failed'] ?? false),
            'code' => $code, 'name' => $r['qr']['name'] ?? ''], 'public');
        exit;
    }

    public function document(string $token): void
    {
        $this->headers();
        if (!QrScans::allow('document')) {
            http_response_code(429);
            header('Retry-After: 60');
            $this->view('qr/public', ['title' => t('qr.pub.title.rate_limited'), 'state' => 'rate_limited', 'failed' => false, 'code' => '', 'name' => ''], 'public');
            return;
        }
        $a = QrAssets::byToken($token);
        $path = QrAssets::path($a);
        if (!$a || !$path) {
            http_response_code(404);
            $this->view('qr/public', ['title' => t('qr.pub.title.not_found'), 'state' => 'not_found', 'failed' => false, 'code' => '', 'name' => ''], 'public');
            return;
        }
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $a['original_name']) ?: 'document.pdf';
        header('Content-Type: application/pdf');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: inline; filename="' . $name . '"');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        readfile($path);
        exit;
    }
}
