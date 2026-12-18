<?php
declare(strict_types=1);

namespace App\Services\Proof;

use App\Core\Auth;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Mailer;
use App\Core\Request;
use App\Core\Settings;
use App\Services\CustomerMailService;

/**
 * Lien client sécurisé : jeton aléatoire de 192 bits (48 caractères hexadécimaux), seul son hachage sert à la
 * recherche ; il expire, se révoque, et ne révèle aucun identifiant séquentiel. Code de vérification (OTP)
 * facultatif avant toute décision. Limitation des tentatives par adresse IP.
 */
final class ProofPortal
{
    public const BAD_TOKEN_LIMIT = 20;      // liens invalides par IP et par 10 minutes
    public const OTP_SEND_LIMIT = 5;        // envois de code par lien et par heure
    public const OTP_MAX_ATTEMPTS = 5;      // essais par code
    public const ACTION_LIMIT = 60;         // actions (commentaires, décisions) par IP et par 10 minutes

    private static function db(): Database
    {
        return Database::instance();
    }

    public static function url(string $token): string
    {
        return url('bat/' . $token);
    }

    /** Crée un nouveau lien (les liens précédents sont révoqués). Retourne l'URL complète. */
    public static function createLink(int $proofId, ?int $days = null): string
    {
        $p = ProofService::get($proofId);
        $days ??= max(1, min(180, (int) Settings::get('proof_link_days', 14)));
        do {
            $token = bin2hex(random_bytes(24));
        } while (ctype_digit($token)); // le routeur convertirait un jeton tout en chiffres en entier
        $expires = time() + $days * 86400;
        if ($p['deadline'] && (bool) Settings::get('proof_expire_on_deadline', true)) {
            // Le lien ne survit pas à l'échéance (plus 1 jour de grâce pour le fuseau du client)
            $expires = min($expires, max(time() + 3600, strtotime((string) $p['deadline']) + 86400));
        }
        $db = self::db();
        $db->transaction(static function (Database $db) use ($proofId, $token, $expires): void {
            $db->query('UPDATE client_proof_tokens SET revoked_at = NOW() WHERE proof_id = ? AND revoked_at IS NULL', [$proofId]);
            $db->insert('client_proof_tokens', ['proof_id' => $proofId, 'token_hash' => hash('sha256', $token), 'token_enc' => self::encrypt($token),
                'token_hint' => substr($token, 0, 6), 'expires_at' => date('Y-m-d H:i:s', $expires), 'created_by' => Auth::id()]);
        });
        ProofAudit::log($proofId, 'link_created', 'Lien client ' . substr($token, 0, 6) . '… valable jusqu\'au ' . date('d/m/Y H:i', $expires));
        return self::url($token);
    }

    private static function encrypt(string $token): ?string
    {
        try {
            return Crypto::encrypt($token);
        } catch (\Throwable) {
            return null; // pas de clé applicative : le lien ne pourra être recopié, seulement régénéré
        }
    }

    public static function activeToken(int $proofId): ?array
    {
        return self::db()->fetch('SELECT * FROM client_proof_tokens WHERE proof_id = ? AND revoked_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1', [$proofId]) ?: null;
    }

    /** URL du lien actif (déchiffré) ou null. */
    public static function activeUrl(int $proofId): ?string
    {
        $t = self::activeToken($proofId);
        if (!$t || !$t['token_enc']) {
            return null;
        }
        try {
            $plain = Crypto::decrypt((string) $t['token_enc']);
        } catch (\Throwable) {
            return null;
        }
        return preg_match('/^[a-f0-9]{48}$/', $plain) && hash_equals((string) $t['token_hash'], hash('sha256', $plain)) ? self::url($plain) : null;
    }

    public static function revokeAll(int $proofId): void
    {
        $n = self::db()->query('UPDATE client_proof_tokens SET revoked_at = NOW() WHERE proof_id = ? AND revoked_at IS NULL', [$proofId])->rowCount();
        if ($n) {
            ProofAudit::log($proofId, 'link_revoked', $n . ' lien(s) révoqué(s)');
        }
    }

    public static function tokens(int $proofId): array
    {
        return self::db()->fetchAll('SELECT t.id, t.token_hint, t.expires_at, t.revoked_at, t.use_count, t.last_used_at, t.otp_verified_at, t.created_at, u.full_name AS creator
            FROM client_proof_tokens t LEFT JOIN users u ON u.id = t.created_by WHERE t.proof_id = ? ORDER BY t.id DESC', [$proofId]);
    }

    /**
     * Résout un jeton. Retourne ['state' => ok|expired|invalid, 'token' => …, 'proof' => …].
     * « expired » : jeton connu mais expiré / révoqué / épreuve close par expiration.
     */
    public static function resolve(string $token): array
    {
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            self::attempt('bad_token');
            return ['state' => 'invalid'];
        }
        $db = self::db();
        $t = $db->fetch('SELECT * FROM client_proof_tokens WHERE token_hash = ?', [hash('sha256', $token)]);
        if (!$t) {
            self::attempt('bad_token');
            return ['state' => 'invalid'];
        }
        $p = ProofService::find((int) $t['proof_id']);
        if (!$p || $p['status'] === 'cancelled') {
            return ['state' => 'invalid'];
        }
        if ($t['revoked_at'] !== null || strtotime((string) $t['expires_at']) <= time() || $p['status'] === 'expired') {
            return ['state' => 'expired', 'proof' => $p, 'token' => $t];
        }
        $db->query('UPDATE client_proof_tokens SET use_count = use_count + 1, last_used_at = NOW() WHERE id = ?', [$t['id']]);
        return ['state' => 'ok', 'token' => $t, 'proof' => $p];
    }

    /* ------------------------------------------------------------------ Limitation */

    public static function attempt(string $kind, ?int $tokenId = null): void
    {
        try {
            self::db()->insert('client_proof_access_attempts', ['ip_address' => Request::ip(), 'kind' => $kind, 'token_id' => $tokenId]);
        } catch (\Throwable) {
        }
    }

    public static function allowed(string $kind, int $limit, int $minutes = 10, ?int $tokenId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM client_proof_access_attempts WHERE kind = ? AND created_at > (NOW() - INTERVAL ' . (int) $minutes . ' MINUTE) AND ';
        $n = $tokenId !== null
            ? (int) self::db()->fetchColumn($sql . 'token_id = ?', [$kind, $tokenId])
            : (int) self::db()->fetchColumn($sql . 'ip_address = ?', [$kind, Request::ip()]);
        return $n < $limit;
    }

    public static function purgeAttempts(): int
    {
        return self::db()->query('DELETE FROM client_proof_access_attempts WHERE created_at < (NOW() - INTERVAL 2 DAY)')->rowCount();
    }

    /* ------------------------------------------------------------------ Code de vérification (OTP) */

    private static function otpHash(int $tokenId, string $code): string
    {
        return hash_hmac('sha256', $tokenId . ':' . $code, (string) \App\Core\Config::get('app.key', 'hoc'));
    }

    /** Destinations possibles du code : e-mail du client, WhatsApp (fenêtre de 24 h ouverte). */
    public static function otpChannels(array $p): array
    {
        $out = [];
        $email = trim((string) ($p['customer_email'] ?? ''));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) && CustomerMailService::enabled()) {
            $out['email'] = self::mask($email, true);
        }
        try {
            $conv = \App\Services\WhatsApp\WaAccounts::default() ? \App\Services\WhatsApp\WaInbox::conversationForCustomer((int) $p['customer_id']) : null;
            if ($conv) {
                $conv = \App\Services\WhatsApp\WaInbox::find((int) $conv['id']);
                if ($conv && $conv['consent'] !== 'opted_out' && \App\Services\WhatsApp\WaInbox::inWindow($conv)) {
                    $out['whatsapp'] = self::mask((string) $conv['wa_id'], false);
                }
            }
        } catch (\Throwable) {
        }
        return $out;
    }

    private static function mask(string $v, bool $email): string
    {
        if ($email) {
            [$u, $d] = explode('@', $v, 2) + [1 => ''];
            return mb_substr($u, 0, 2) . str_repeat('•', max(2, mb_strlen($u) - 2)) . '@' . $d;
        }
        return str_repeat('•', max(0, strlen($v) - 3)) . substr($v, -3);
    }

    /** Envoie un code à 6 chiffres. Retourne la destination masquée. */
    public static function sendOtp(array $token, array $p, string $channel): string
    {
        $tid = (int) $token['id'];
        if (!self::allowed('otp_send', self::OTP_SEND_LIMIT, 60, $tid)) {
            throw new \DomainException(t('cp.err.otp_too_many'));
        }
        $channels = self::otpChannels($p);
        if (!isset($channels[$channel])) {
            throw new \DomainException(t('cp.err.otp_no_channel'));
        }
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        self::db()->update('client_proof_tokens', ['otp_hash' => self::otpHash($tid, $code), 'otp_expires_at' => date('Y-m-d H:i:s', time() + 600), 'otp_attempts' => 0],
            'id = :id', ['id' => $tid]);
        self::attempt('otp_send', $tid);
        $text = t('cp.otp_message', ['code' => $code, 'n' => $p['number']]);
        if ($channel === 'email') {
            $mailer = new Mailer();
            $ok = $mailer->send((string) $p['customer_email'], t('cp.otp_subject', ['n' => $p['number']]),
                Mailer::template(t('cp.otp_subject', ['n' => $p['number']]), '<p style="font-size:15px">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8')
                    . '</p><p style="font-size:30px;font-weight:700;letter-spacing:6px">' . $code . '</p>'));
            if (!$ok) {
                Logger::error('OTP BAT par e-mail non envoyé : ' . $mailer->lastError());
                throw new \DomainException(t('cp.err.otp_send_failed'));
            }
        } else {
            $conv = \App\Services\WhatsApp\WaInbox::conversationForCustomer((int) $p['customer_id']);
            try {
                \App\Services\WhatsApp\WaSender::sendText((int) $conv['id'], $text, ['automation_code' => 'proof_otp', 'automation_ref' => 'otp:' . $tid . ':' . time()]);
            } catch (\Throwable $e) {
                Logger::error('OTP BAT par WhatsApp non envoyé : ' . $e->getMessage());
                throw new \DomainException(t('cp.err.otp_send_failed'));
            }
        }
        ProofAudit::log((int) $p['id'], 'otp_sent', 'Code de vérification envoyé par ' . $channel . ' (' . $channels[$channel] . ')', null, 'system');
        return $channels[$channel];
    }

    public static function verifyOtp(array $token, string $code): bool
    {
        $t = self::db()->fetch('SELECT * FROM client_proof_tokens WHERE id = ?', [(int) $token['id']]);
        $code = preg_replace('/\D/', '', $code) ?? '';
        if (!$t || !$t['otp_hash'] || strtotime((string) $t['otp_expires_at']) < time()) {
            throw new \DomainException(t('cp.err.otp_expired'));
        }
        if ((int) $t['otp_attempts'] >= self::OTP_MAX_ATTEMPTS) {
            throw new \DomainException(t('cp.err.otp_locked'));
        }
        if (strlen($code) !== 6 || !hash_equals((string) $t['otp_hash'], self::otpHash((int) $t['id'], $code))) {
            self::db()->query('UPDATE client_proof_tokens SET otp_attempts = otp_attempts + 1 WHERE id = ?', [$t['id']]);
            self::attempt('otp_fail', (int) $t['id']);
            return false;
        }
        self::db()->update('client_proof_tokens', ['otp_hash' => null, 'otp_verified_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $t['id']]);
        ProofAudit::log((int) $t['proof_id'], 'otp_verified', 'Identité vérifiée par code', null, 'customer');
        return true;
    }
}
