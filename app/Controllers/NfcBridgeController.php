<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Logger;
use App\Core\Request;
use App\Services\Nfc\NfcHardwareException;
use App\Services\Nfc\NfcProgramming;
use App\Services\Nfc\NfcSetup;
use App\Services\Qr\QrScans;

/**
 * API du pont NFC local (tools/nfc-bridge) : pas de session ni de jeton CSRF, chaque requête est signée
 * (HMAC-SHA256 du poste, horodatage, nonce à usage unique) et HTTPS est exigé hors poste local.
 *   POST api/nfc/bridge/hello   présentation du poste (lecteur PC/SC, version)
 *   POST api/nfc/bridge/next    prochaine opération (programmer / vérifier / enregistrer, ou idle)
 *   POST api/nfc/bridge/report  résultat brut lu sur la puce ; le serveur refait toute la vérification
 */
final class NfcBridgeController extends Controller
{
    private const MAX_BODY = 65536;

    private function handle(string $action): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $send = static function (int $code, array $data): void {
            http_response_code($code);
            echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        };
        if (!NfcSetup::tablesExist()) {
            $send(503, ['ok' => false, 'code' => 'module_missing', 'message' => 'Module NFC non installé']);
            return;
        }
        if (!QrScans::allow('nfc_bridge', 240)) {
            $send(429, ['ok' => false, 'code' => 'rate_limited', 'message' => 'Trop de requêtes']);
            return;
        }
        $raw = (string) file_get_contents('php://input', false, null, 0, self::MAX_BODY + 1);
        if (strlen($raw) > self::MAX_BODY) {
            $send(413, ['ok' => false, 'code' => 'too_large', 'message' => 'Requête trop volumineuse']);
            return;
        }
        $path = 'api/nfc/bridge/' . $action;
        try {
            $reader = NfcProgramming::authenticate('POST', $path, [
                'key' => $_SERVER['HTTP_X_NFC_KEY'] ?? '', 'time' => $_SERVER['HTTP_X_NFC_TIME'] ?? '',
                'nonce' => $_SERVER['HTTP_X_NFC_NONCE'] ?? '', 'signature' => $_SERVER['HTTP_X_NFC_SIGNATURE'] ?? '',
            ], $raw, Request::ip(), Request::isHttps());
        } catch (NfcHardwareException $e) {
            $send(in_array($e->codeName, ['https_required'], true) ? 403 : 401, ['ok' => false, 'code' => $e->codeName, 'message' => $e->getMessage()]);
            return;
        }
        $in = $raw !== '' ? json_decode($raw, true) : [];
        if (!is_array($in)) {
            $send(400, ['ok' => false, 'code' => 'bad_json', 'message' => 'JSON invalide']);
            return;
        }
        try {
            $out = match ($action) {
                'hello' => NfcProgramming::hello($reader, $in + ['_ip' => Request::ip()]),
                'next' => NfcProgramming::next($reader),
                'report' => NfcProgramming::report($reader, $in),
            };
            $send(200, $out + ['ok' => $out['ok'] ?? true]);
        } catch (NfcHardwareException $e) {
            $send(409, ['ok' => false, 'code' => $e->codeName, 'message' => $e->getMessage()]);
        } catch (\DomainException $e) {
            $send(409, ['ok' => false, 'code' => 'refused', 'message' => $e->getMessage()]);
        } catch (\Throwable $e) {
            Logger::error('Pont NFC (' . $action . ') : ' . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
            $send(500, ['ok' => false, 'code' => 'server_error', 'message' => 'Erreur serveur']);
        }
    }

    public function hello(): void
    {
        $this->handle('hello');
    }

    public function next(): void
    {
        $this->handle('next');
    }

    public function report(): void
    {
        $this->handle('report');
    }
}
