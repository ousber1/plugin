<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Logger;
use App\Services\WhatsApp\WaMedia;
use App\Services\WhatsApp\WaSender;
use App\Services\WhatsApp\WaWebhook;

/**
 * Point d'entrée public du webhook Meta (URL de rappel à déclarer dans l'application Meta) :
 *   GET  : vérification de l'abonnement (hub.mode / hub.verify_token / hub.challenge)
 *   POST : évènements signés (X-Hub-Signature-256, secret de l'application) — pas de jeton CSRF ni de session.
 * L'évènement est enregistré puis acquitté immédiatement ; le traitement suit la réponse.
 */
final class WhatsAppWebhookController extends Controller
{
    public function verify(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        // PHP remplace les points des noms de paramètres : hub.mode → hub_mode
        $challenge = WaWebhook::verify((string) ($_GET['hub_mode'] ?? ''), (string) ($_GET['hub_verify_token'] ?? ''), (string) ($_GET['hub_challenge'] ?? ''));
        if ($challenge === null) {
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        echo $challenge;
    }

    public function receive(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        $len = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($len > WaWebhook::MAX_BODY) {
            http_response_code(413);
            echo 'Too large';
            return;
        }
        $raw = (string) file_get_contents('php://input', false, null, 0, WaWebhook::MAX_BODY + 1);
        if ($raw === '' || strlen($raw) > WaWebhook::MAX_BODY) {
            http_response_code(400);
            echo 'Bad request';
            return;
        }
        $acc = WaWebhook::signedBy($raw, (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? ''));
        if (!$acc) {
            Logger::warning('Webhook WhatsApp refusé : signature absente ou invalide (' . ($_SERVER['REMOTE_ADDR'] ?? '?') . ').');
            http_response_code(401);
            echo 'Invalid signature';
            return;
        }
        $eventId = WaWebhook::store($raw, (int) $acc['id']);
        http_response_code(200);
        echo 'EVENT_RECEIVED';
        if ($eventId === null) {
            return; // renvoi d'un évènement déjà reçu
        }
        // Acquittement immédiat (Meta attend une réponse rapide), puis traitement
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            @litespeed_finish_request();
        }
        ignore_user_abort(true);
        @set_time_limit(120);
        WaWebhook::process($eventId);
        try {
            WaSender::processQueue(10);
            WaMedia::downloadPending(10);
        } catch (\Throwable $e) {
            Logger::error('Webhook WhatsApp (suite) : ' . $e->getMessage());
        }
    }
}
