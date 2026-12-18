<?php
declare(strict_types=1);

namespace App\Services\Proof;

use App\Core\Database;
use App\Core\Lang;
use App\Services\CustomerMailService;

/**
 * Contenu des e-mails clients des épreuves (file « customer_emails » existante), dans la langue de l'épreuve.
 * L'e-mail d'accord joint le certificat PDF.
 */
final class ProofMail
{
    /** @return array{0:string,1:array} corps HTML (après la salutation) et pièces jointes */
    public static function compose(array $m): array
    {
        $p = ProofService::find((int) $m['entity_id']) ?? throw new \RuntimeException('Épreuve supprimée.');
        $event = 'ready';
        foreach (array_keys(ProofNotifier::CUSTOMER_EVENTS) as $e) {
            if (str_starts_with((string) $m['event'], 'proof_' . $e . '_')) {
                $event = $e;
                break;
            }
        }
        $prevLocale = Lang::locale();
        Lang::use($p['lang']);
        try {
            $h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
            $dir = $p['lang'] === 'ar' ? ' dir="rtl"' : '';
            $body = '<div' . $dir . '><p style="font-size:15px;line-height:1.55;margin:0 0 14px"><strong>' . $h(t('cp.mail.intro.' . $event)) . '</strong></p>';
            $v = $p['current_version_id'] ? Database::instance()->fetch('SELECT * FROM client_proof_versions WHERE id = ?', [$p['current_version_id']]) : null;
            $rows = [[t('cp.f.number'), $p['number']], [t('cp.f.project'), $p['title']]];
            if ($v) {
                $rows[] = [t('cp.f.version'), 'V' . $v['version_no'] . ' — ' . $v['label']];
            }
            if ($p['deadline'] && in_array($event, ['ready', 'new_version', 'reminder', 'deadline'], true)) {
                $rows[] = [t('cp.f.deadline'), date('d/m/Y H:i', strtotime((string) $p['deadline']))];
            }
            $body .= CustomerMailService::table($rows);
            if ($v && $v['note'] && in_array($event, ['new_version', 'ready'], true)) {
                $body .= '<p style="font-size:14px;color:#444;margin:0 0 14px">' . nl2br($h($v['note'])) . '</p>';
            }
            $attachments = [];
            if (in_array($event, ['ready', 'new_version', 'reminder', 'deadline'], true)) {
                $url = ProofPortal::activeUrl((int) $p['id']);
                if ($url === null) {
                    throw new \RuntimeException('Aucun lien de validation actif.');
                }
                $body .= CustomerMailService::button($url, t('cp.mail.button'));
                $body .= '<p style="font-size:13px;color:#666;margin:0 0 14px">' . $h(t('cp.mail.no_production')) . '</p>';
            }
            if ($event === 'approved') {
                $a = Database::instance()->fetch("SELECT id, certificate_no FROM client_proof_approvals WHERE proof_id = ? AND decision = 'approved' ORDER BY id DESC LIMIT 1", [$p['id']]);
                if ($a) {
                    $attachments[] = ['name' => 'certificat-' . preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $a['certificate_no']) . '.pdf',
                        'content' => ProofCertificate::pdf((int) $a['id']), 'mime' => 'application/pdf'];
                    $body .= '<p style="font-size:14px;margin:0 0 14px">' . $h(t('cp.mail.certificate_attached', ['n' => $a['certificate_no']])) . '</p>';
                }
            }
            return [$body . '</div>', $attachments];
        } finally {
            Lang::use($prevLocale);
        }
    }
}
