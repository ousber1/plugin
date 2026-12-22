<?php
/** Petites fonctions d'affichage du module NFC. */
if (!function_exists('nfc_badge')) {
    function nfc_badge(string $domain, ?string $status): string
    {
        $colors = [
            'available' => 'success', 'reserved' => 'info', 'assigned' => 'primary', 'programmed' => 'primary', 'verified' => 'success', 'defective' => 'danger',
            'blocked' => 'dark', 'pending' => 'secondary', 'qc_passed' => 'success', 'qc_failed' => 'danger', 'delivered' => 'success', 'revoked' => 'dark',
            'draft' => 'secondary', 'active' => 'success', 'suspended' => 'warning', 'open' => 'primary', 'on_hold' => 'warning', 'completed' => 'success',
            'cancelled' => 'secondary', 'waiting_approval' => 'info', 'approved' => 'success', 'changes_requested' => 'warning', 'rejected' => 'danger',
            'disabled' => 'secondary', 'success' => 'success', 'failure' => 'danger', 'pass' => 'success', 'fail' => 'danger', 'expired' => 'secondary',
            'sent' => 'info', 'override' => 'warning', 'closed' => 'secondary',
        ];
        $s = (string) $status;
        $key = 'nfc.' . $domain . '.' . $s;
        $label = t($key);
        return '<span class="badge text-bg-' . ($colors[$s] ?? 'secondary') . '">' . e($label === $key ? $s : $label) . '</span>';
    }

    function nfc_stage(string $stage): string
    {
        return '<span class="nfc-stage nfc-stage-' . e($stage) . '">' . e(t('nfc.stage.' . $stage)) . '</span>';
    }

    function nfc_route(string $route): string
    {
        return '<span class="badge rounded-pill ' . ($route === 'custom' ? 'text-bg-warning' : 'text-bg-info') . '">' . e(t('nfc.route.' . $route)) . '</span>';
    }

    function nfc_demo(mixed $isDemo): string
    {
        return (int) $isDemo ? ' <span class="badge text-bg-danger nfc-demo">DEMO</span>' : '';
    }

    function nfc_name(array $row, string $field = 'name'): string
    {
        return \App\Core\Lang::locale() === 'ar' && !empty($row[$field . '_ar']) ? (string) $row[$field . '_ar'] : (string) ($row[$field] ?? '');
    }
}
