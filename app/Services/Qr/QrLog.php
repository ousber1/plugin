<?php
declare(strict_types=1);

namespace App\Services\Qr;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;

/** Journal d'activité du module (qr_code_activity_logs) + journal général de l'application. */
final class QrLog
{
    public static function log(string $action, string $details, ?int $qrId = null, ?int $campaignId = null, ?int $batchId = null): void
    {
        try {
            Database::instance()->insert('qr_code_activity_logs', ['qr_id' => $qrId, 'campaign_id' => $campaignId, 'batch_id' => $batchId,
                'action' => mb_substr($action, 0, 40), 'details' => mb_substr($details, 0, 4000), 'user_id' => Auth::id()]);
            AuditLog::log($action, 'qr', $qrId ? 'qr_code' : ($campaignId ? 'qr_campaign' : ($batchId ? 'qr_bulk' : 'qr')), $qrId ?? $campaignId ?? $batchId, mb_substr($details, 0, 250));
        } catch (\Throwable) {
        }
    }

    public static function forQr(int $qrId, int $limit = 50): array
    {
        return Database::instance()->fetchAll('SELECT l.*, u.full_name AS user_name FROM qr_code_activity_logs l LEFT JOIN users u ON u.id = l.user_id
            WHERE l.qr_id = ? ORDER BY l.id DESC LIMIT ' . (int) $limit, [$qrId]);
    }
}
