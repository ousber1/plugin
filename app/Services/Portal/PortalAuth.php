<?php
declare(strict_types=1);

namespace App\Services\Portal;

use App\Core\Auth;
use App\Core\DocumentNumber;
use App\Core\Request;
use App\Core\Session;

/**
 * Comptes clients du portail : inscription, vérification de l'e-mail, connexion,
 * sessions révocables, mot de passe oublié, invitations envoyées par l'équipe.
 * Totalement séparé de la connexion du personnel (clés de session et limitation propres).
 */
final class PortalAuth
{
    private const SESSION_PC = 'portal_pc';
    private const SESSION_SID = 'portal_sid';
    private static ?array $current = null;
    private static bool $resolved = false;

    public static function current(): ?array
    {
        if (self::$resolved) {
            return self::$current;
        }
        self::$resolved = true;
        $pcId = (int) Session::get(self::SESSION_PC, 0);
        $sid = (string) Session::get(self::SESSION_SID, '');
        if ($pcId <= 0 || $sid === '' || !Portal::tablesExist()) {
            return self::$current = null;
        }
        $db = Portal::db();
        $s = $db->fetch('SELECT * FROM portal_customer_sessions WHERE session_hash = ? AND portal_customer_id = ? AND revoked_at IS NULL', [hash('sha256', $sid), $pcId]);
        $idle = max(15, (int) Portal::setting('portal_session_minutes', 240));
        if (!$s || strtotime((string) $s['last_seen_at']) < time() - $idle * 60) {
            if ($s) {
                $db->query('UPDATE portal_customer_sessions SET revoked_at = NOW() WHERE id = ?', [$s['id']]);
            }
            Session::forget(self::SESSION_PC);
            Session::forget(self::SESSION_SID);
            return self::$current = null;
        }
        $pc = self::find($pcId);
        if (!$pc || $pc['status'] !== 'active') {
            return self::$current = null;
        }
        if (strtotime((string) $s['last_seen_at']) < time() - 60) {
            $db->query('UPDATE portal_customer_sessions SET last_seen_at = NOW() WHERE id = ?', [$s['id']]);
        }
        return self::$current = $pc;
    }

    public static function reset(): void
    {
        self::$current = null;
        self::$resolved = false;
    }

    public static function find(int $id): ?array
    {
        return Portal::db()->fetch('SELECT pc.*, c.full_name, c.company_name, c.phone, c.whatsapp, c.address, c.city, c.ice, c.type AS customer_type, c.code AS customer_code
            FROM portal_customers pc JOIN customers c ON c.id = pc.customer_id WHERE pc.id = ? AND c.deleted_at IS NULL', [$id]) ?: null;
    }

    public static function displayName(array $pc): string
    {
        return trim((string) ($pc['company_name'] ?? '')) !== '' && trim((string) ($pc['full_name'] ?? '')) === ''
            ? (string) $pc['company_name'] : (string) ($pc['full_name'] ?? $pc['email']);
    }

    private static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * Inscription. Retourne ['pc_id', 'verify_url' (si vérification requise), 'active' bool].
     * Une fiche client existante avec le même e-mail est rattachée (pas de doublon), mais
     * seulement après vérification de l'adresse, qui prouve que le compte appartient bien à ce client.
     */
    public static function register(array $in): array
    {
        if (!(bool) Portal::setting('portal_registration', true)) {
            throw new \DomainException(t('op.err.registration_closed'));
        }
        if (!Portal::allowed('register', 5, 60)) {
            throw new \DomainException(t('op.err.too_many'));
        }
        $email = self::normalizeEmail((string) ($in['email'] ?? ''));
        $name = trim((string) ($in['full_name'] ?? ''));
        $company = trim((string) ($in['company_name'] ?? ''));
        $phone = preg_replace('/[^0-9+ ]/', '', (string) ($in['phone'] ?? ''));
        $pw = (string) ($in['password'] ?? '');
        $lang = in_array($in['lang'] ?? 'fr', ['fr', 'ar'], true) ? $in['lang'] : 'fr';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            throw new \DomainException(t('op.err.email'));
        }
        if (mb_strlen($name) < 3 || mb_strlen($name) > 150) {
            throw new \DomainException(t('op.err.name'));
        }
        if (strlen(preg_replace('/\D/', '', $phone)) < 9) {
            throw new \DomainException(t('op.err.phone'));
        }
        if (Auth::passwordErrors($pw, 8)) {
            throw new \DomainException(t('op.err.password'));
        }
        if ($pw !== (string) ($in['password_confirm'] ?? '')) {
            throw new \DomainException(t('op.err.password_match'));
        }
        if (empty($in['terms'])) {
            throw new \DomainException(t('op.err.terms'));
        }
        $db = Portal::db();
        Portal::log('register', $email);
        if ($db->fetchColumn('SELECT id FROM portal_customers WHERE email = ?', [$email])) {
            throw new \DomainException(t('op.err.email_taken'));
        }
        $requireVerify = (bool) Portal::setting('portal_require_verification', true);
        return $db->transaction(function () use ($db, $email, $name, $company, $phone, $pw, $lang, $requireVerify): array {
            $existing = $db->fetch('SELECT id FROM customers WHERE LOWER(email) = ? AND deleted_at IS NULL AND is_walk_in = 0 ORDER BY id LIMIT 1', [$email]);
            if ($existing && $db->fetchColumn('SELECT id FROM portal_customers WHERE customer_id = ?', [$existing['id']])) {
                throw new \DomainException(t('op.err.email_taken'));
            }
            $mustVerify = $requireVerify || $existing;
            if ($existing) {
                $customerId = (int) $existing['id'];
            } else {
                // Code client du POS ; un code déjà pris (import, saisie manuelle) est sauté
                $code = DocumentNumber::next('customer');
                for ($i = 0; $i < 50 && $db->fetchColumn('SELECT id FROM customers WHERE code = ?', [$code]); $i++) {
                    $code = DocumentNumber::next('customer');
                }
                $customerId = $db->insert('customers', [
                    'code' => $code, 'type' => $company !== '' ? 'entreprise' : 'particulier',
                    'full_name' => mb_substr($name, 0, 150), 'company_name' => $company !== '' ? mb_substr($company, 0, 150) : null,
                    'phone' => mb_substr($phone, 0, 30), 'whatsapp' => mb_substr($phone, 0, 30), 'email' => $email, 'price_list_id' => 1,
                ]);
            }
            $token = Portal::token();
            $pcId = $db->insert('portal_customers', [
                'customer_id' => $customerId, 'email' => $email, 'password_hash' => Auth::hashPassword($pw), 'lang' => $lang,
                'status' => $mustVerify ? 'pending' : 'active', 'email_verified_at' => null,
                'verify_token_hash' => $mustVerify ? hash('sha256', $token) : null,
                'verify_expires_at' => $mustVerify ? date('Y-m-d H:i:s', time() + 3 * 86400) : null,
            ]);
            Portal::log('registered', $existing ? 'fiche client existante rattachée' : 'nouvelle fiche client', $pcId);
            $url = $mustVerify ? url('client/verify/' . $token) : null;
            if ($url) {
                PortalNotifier::accountMail($pcId, 'account_verify', $url);
            }
            return ['pc_id' => $pcId, 'verify_url' => $url, 'active' => !$mustVerify, 'linked' => (bool) $existing];
        });
    }

    public static function verify(string $token): ?int
    {
        $db = Portal::db();
        $pc = $db->fetch('SELECT id, status FROM portal_customers WHERE verify_token_hash = ? AND verify_expires_at > NOW()', [hash('sha256', $token)]);
        if (!$pc || $pc['status'] === 'disabled') {
            return null;
        }
        $db->query("UPDATE portal_customers SET email_verified_at = NOW(), verify_token_hash = NULL, verify_expires_at = NULL, status = 'active' WHERE id = ?", [$pc['id']]);
        Portal::log('verified', '', (int) $pc['id']);
        return (int) $pc['id'];
    }

    /** Connexion. Lève une exception avec un message neutre en cas d'échec. */
    public static function attempt(string $email, string $password): array
    {
        $email = self::normalizeEmail($email);
        if (!Portal::allowed('login_fail', 10, 15)) {
            throw new \DomainException(t('op.err.too_many'));
        }
        $db = Portal::db();
        $pc = $db->fetch('SELECT * FROM portal_customers WHERE email = ?', [$email]);
        if ($pc && $pc['locked_until'] && strtotime((string) $pc['locked_until']) > time()) {
            Portal::log('login_fail', 'compte verrouillé', (int) $pc['id']);
            throw new \DomainException(t('op.err.locked'));
        }
        if (!$pc || !$pc['password_hash'] || !password_verify($password, (string) $pc['password_hash'])) {
            Portal::log('login_fail', $email, $pc ? (int) $pc['id'] : null);
            if ($pc) {
                $fails = (int) $pc['failed_logins'] + 1;
                $db->query('UPDATE portal_customers SET failed_logins = ?, locked_until = ? WHERE id = ?',
                    [$fails >= 5 ? 0 : $fails, $fails >= 5 ? date('Y-m-d H:i:s', time() + 900) : null, $pc['id']]);
            }
            throw new \DomainException(t('op.err.credentials'));
        }
        if ($pc['status'] === 'disabled') {
            throw new \DomainException(t('op.err.disabled'));
        }
        if ($pc['status'] === 'pending') {
            throw new \DomainException(t('op.err.not_verified'));
        }
        if (password_needs_rehash((string) $pc['password_hash'], PASSWORD_DEFAULT)) {
            $db->query('UPDATE portal_customers SET password_hash = ? WHERE id = ?', [Auth::hashPassword($password), $pc['id']]);
        }
        self::login((int) $pc['id']);
        return $pc;
    }

    public static function login(int $pcId): void
    {
        $db = Portal::db();
        Session::regenerate();
        $sid = bin2hex(random_bytes(32));
        $db->insert('portal_customer_sessions', ['portal_customer_id' => $pcId, 'session_hash' => hash('sha256', $sid),
            'ip_address' => Request::ip(), 'user_agent' => Request::userAgent() ?: null]);
        $db->query('UPDATE portal_customers SET failed_logins = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?', [$pcId]);
        Session::set(self::SESSION_PC, $pcId);
        Session::set(self::SESSION_SID, $sid);
        $lang = (string) $db->fetchColumn('SELECT lang FROM portal_customers WHERE id = ?', [$pcId]);
        Session::set('portal_lang', $lang ?: 'fr');
        Portal::log('login', '', $pcId);
        self::reset();
    }

    public static function logout(): void
    {
        $sid = (string) Session::get(self::SESSION_SID, '');
        if ($sid !== '') {
            Portal::db()->query('UPDATE portal_customer_sessions SET revoked_at = NOW() WHERE session_hash = ?', [hash('sha256', $sid)]);
        }
        Session::forget(self::SESSION_PC);
        Session::forget(self::SESSION_SID);
        Session::regenerate();
        self::reset();
    }

    /** Révoque toutes les sessions d'un compte (sauf la session courante si demandé). */
    public static function revokeSessions(int $pcId, bool $keepCurrent): int
    {
        $sid = (string) Session::get(self::SESSION_SID, '');
        return Portal::db()->query('UPDATE portal_customer_sessions SET revoked_at = NOW() WHERE portal_customer_id = ? AND revoked_at IS NULL AND session_hash <> ?',
            [$pcId, $keepCurrent && $sid !== '' ? hash('sha256', $sid) : ''])->rowCount();
    }

    /** Mot de passe oublié : réponse identique que le compte existe ou non. Retourne l'URL (tests) ou null. */
    public static function forgot(string $email): ?string
    {
        if (!Portal::allowed('reset', 5, 60)) {
            throw new \DomainException(t('op.err.too_many'));
        }
        Portal::log('reset', self::normalizeEmail($email));
        $pc = Portal::db()->fetch("SELECT id FROM portal_customers WHERE email = ? AND status <> 'disabled'", [self::normalizeEmail($email)]);
        if (!$pc) {
            return null;
        }
        $token = Portal::token();
        Portal::db()->query('UPDATE portal_customers SET reset_token_hash = ?, reset_expires_at = ? WHERE id = ?',
            [hash('sha256', $token), date('Y-m-d H:i:s', time() + 3600), $pc['id']]);
        $url = url('client/reset/' . $token);
        PortalNotifier::accountMail((int) $pc['id'], 'password_reset', $url);
        return $url;
    }

    public static function resetTarget(string $token): ?array
    {
        return Portal::db()->fetch("SELECT * FROM portal_customers WHERE reset_token_hash = ? AND reset_expires_at > NOW() AND status <> 'disabled'", [hash('sha256', $token)]) ?: null;
    }

    public static function resetPassword(string $token, string $pw, string $confirm): int
    {
        $pc = self::resetTarget($token);
        if (!$pc) {
            throw new \DomainException(t('op.err.link_invalid'));
        }
        if (Auth::passwordErrors($pw, 8)) {
            throw new \DomainException(t('op.err.password'));
        }
        if ($pw !== $confirm) {
            throw new \DomainException(t('op.err.password_match'));
        }
        // Le lien reçu par e-mail prouve la propriété de l'adresse : le compte est activé
        Portal::db()->query("UPDATE portal_customers SET password_hash = ?, reset_token_hash = NULL, reset_expires_at = NULL, failed_logins = 0, locked_until = NULL,
            email_verified_at = COALESCE(email_verified_at, NOW()), status = 'active', verify_token_hash = NULL WHERE id = ?", [Auth::hashPassword($pw), $pc['id']]);
        self::revokeSessions((int) $pc['id'], false);
        Portal::log('password_reset', '', (int) $pc['id']);
        return (int) $pc['id'];
    }

    public static function changePassword(int $pcId, string $current, string $pw, string $confirm): void
    {
        $hash = (string) Portal::db()->fetchColumn('SELECT password_hash FROM portal_customers WHERE id = ?', [$pcId]);
        if (!password_verify($current, $hash)) {
            throw new \DomainException(t('op.err.current_password'));
        }
        if (Auth::passwordErrors($pw, 8)) {
            throw new \DomainException(t('op.err.password'));
        }
        if ($pw !== $confirm) {
            throw new \DomainException(t('op.err.password_match'));
        }
        Portal::db()->query('UPDATE portal_customers SET password_hash = ? WHERE id = ?', [Auth::hashPassword($pw), $pcId]);
        self::revokeSessions($pcId, true);
        Portal::log('password_change', '', $pcId);
    }

    /** Invitation par l'équipe d'un client POS existant. Retourne le lien « choisir mon mot de passe ». */
    public static function invite(int $customerId, string $email, int $userId): string
    {
        $email = self::normalizeEmail($email);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \DomainException(t('op.err.email'));
        }
        $db = Portal::db();
        if (!$db->fetchColumn('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL AND is_walk_in = 0', [$customerId])) {
            throw new \DomainException(t('op.err.customer'));
        }
        $token = Portal::token();
        $exp = date('Y-m-d H:i:s', time() + 7 * 86400);
        $pc = $db->fetch('SELECT * FROM portal_customers WHERE customer_id = ?', [$customerId]);
        $other = $db->fetchColumn('SELECT id FROM portal_customers WHERE email = ? AND customer_id <> ?', [$email, $customerId]);
        if ($other) {
            throw new \DomainException(t('op.err.email_taken'));
        }
        if ($pc) {
            $db->query('UPDATE portal_customers SET email = ?, reset_token_hash = ?, reset_expires_at = ? WHERE id = ?', [$email, hash('sha256', $token), $exp, $pc['id']]);
            $pcId = (int) $pc['id'];
        } else {
            $pcId = $db->insert('portal_customers', ['customer_id' => $customerId, 'email' => $email, 'status' => 'pending',
                'reset_token_hash' => hash('sha256', $token), 'reset_expires_at' => $exp, 'invited_by' => $userId]);
        }
        $db->query("UPDATE customers SET email = ? WHERE id = ? AND (email IS NULL OR email = '')", [$email, $customerId]);
        $url = url('client/reset/' . $token);
        PortalNotifier::accountMail($pcId, 'invitation', $url);
        Portal::log('invited', 'par utilisateur ' . $userId, $pcId);
        return $url;
    }

    public static function setStatus(int $pcId, string $status): void
    {
        if (!in_array($status, ['active', 'disabled'], true)) {
            throw new \DomainException('Statut invalide.');
        }
        Portal::db()->query('UPDATE portal_customers SET status = ? WHERE id = ?', [$status, $pcId]);
        if ($status === 'disabled') {
            self::revokeSessions($pcId, false);
        }
    }
}
