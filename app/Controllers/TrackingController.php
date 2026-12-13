<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Services\TrackingService;

/**
 * Page publique de suivi (QR code de la fiche A5 et du bon de livraison).
 * Aucun prix, aucun fichier : uniquement l'avancement. Le personnel connecté
 * voit en plus un bouton vers la fiche interne.
 */
final class TrackingController extends Controller
{
    public function show(string $token): void
    {
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: private, no-store');
        $t = TrackingService::resolve($token);
        if (!$t) {
            http_response_code(404);
            $this->view('public/expired', ['title' => 'Suivi introuvable'], 'public');
            return;
        }
        $row = $t['row'];
        $customer = $this->db->fetch('SELECT full_name, company_name FROM customers WHERE id = ?', [$row['customer_id']]);
        // Prénom / société seulement : la page est accessible à qui possède le QR code
        $who = trim((string) ($customer['company_name'] ?? '')) ?: (explode(' ', trim((string) ($customer['full_name'] ?? '')))[0] ?? '');
        $data = ['title' => 'Suivi ' . $row['number'], 'type' => $t['type'], 'row' => $row, 'who' => $who];
        if ($t['type'] === 'production') {
            $data['steps'] = TrackingService::timeline($row);
            $data['progress'] = TrackingService::progress($row);
            $data['deliveries'] = $this->db->fetchAll("SELECT number, status, delivery_date, delivered_at, recipient_name, tracking_token FROM deliveries WHERE production_order_id = ? AND status <> 'cancelled' ORDER BY id", [$row['id']]);
            $data['staffUrl'] = Auth::check() && can('production.view') ? url('production/' . $row['id']) : null;
        } else {
            $data['items'] = $this->db->fetchAll('SELECT description, dimensions, unit, quantity FROM delivery_items WHERE delivery_id = ? ORDER BY sort_order, id', [$row['id']]);
            $data['staffUrl'] = Auth::check() && can('deliveries.view') ? url('deliveries/' . $row['id']) : null;
        }
        $this->view('public/tracking', $data, 'public');
    }
}
