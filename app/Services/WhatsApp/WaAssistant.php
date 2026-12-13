<?php
declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Core\Database;
use App\Core\Settings;
use App\Services\Ai\AiException;
use App\Services\Ai\AiJobs;
use App\Services\PricingService;
use App\Services\QuotationService;

/**
 * Assistant IA (facultatif) : comprend l'arabe, la darija et le français, détecte l'intention,
 * extrait les caractéristiques (produit, quantité, dimensions, matière), résume, propose une réponse
 * et des produits du catalogue avec les prix du POS.
 *
 * Il ne fait que des PROPOSITIONS : il n'envoie rien, ne confirme ni prix, ni paiement, ni commande.
 * Le brouillon de devis n'est créé que sur clic d'un agent autorisé, au statut « brouillon ».
 */
final class WaAssistant
{
    public const INTENTS = [
        'quote_request' => 'Demande de devis / prix', 'order' => 'Commande', 'order_status' => 'Suivi de commande', 'payment' => 'Paiement',
        'complaint' => 'Réclamation', 'information' => 'Renseignement', 'design' => 'Création graphique', 'greeting' => 'Salutation', 'other' => 'Autre',
    ];

    public static function enabled(): bool
    {
        return (bool) Settings::get('wa_ai_enabled', true);
    }

    public static function schema(): array
    {
        $s = ['type' => 'string'];
        return ['type' => 'object', 'additionalProperties' => false,
            'required' => ['intent', 'language', 'summary', 'urgency', 'items', 'deadline', 'missing_info', 'suggested_reply'],
            'properties' => [
                'intent' => ['type' => 'string', 'enum' => array_keys(self::INTENTS)],
                'language' => ['type' => 'string', 'enum' => ['fr', 'ar', 'darija', 'en', 'other']],
                'summary' => $s, 'urgency' => ['type' => 'string', 'enum' => ['low', 'normal', 'high']],
                'items' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false,
                    'required' => ['product', 'quantity', 'width_cm', 'height_cm', 'material', 'finishing', 'keywords'],
                    'properties' => ['product' => $s, 'quantity' => ['type' => 'number'], 'width_cm' => ['type' => 'number'], 'height_cm' => ['type' => 'number'],
                        'material' => $s, 'finishing' => $s, 'keywords' => ['type' => 'array', 'items' => $s]]]],
                'deadline' => $s, 'missing_info' => ['type' => 'array', 'items' => $s], 'suggested_reply' => $s,
            ]];
    }

    private static function system(): string
    {
        return 'You assist the sales team of a printing and advertising agency in Morocco (business cards, flyers, banners, roll-ups, stickers, signage, DTF, packaging). '
            . 'You read WhatsApp conversations written in French, Modern Standard Arabic, Moroccan Darija (Arabic script or Latin "arabizi" such as "bghit", "chhal", "3afak") or English. '
            . 'Extract the customer intent and the technical specifications. Quantities and dimensions must be numbers; use 0 when unknown; convert mm/m to cm. '
            . 'keywords: 2-4 short French catalogue search words per item (e.g. "carte visite", "flyer", "bâche", "roll up", "autocollant"). '
            . 'suggested_reply: a short, polite reply in the customer\'s language and script, for an employee to review. '
            . 'NEVER state or confirm a price, a payment, a delivery date or an order in suggested_reply: say the team will confirm the quotation. '
            . 'missing_info: what the agency still needs to quote (in French).';
    }

    /** Analyse la conversation. Retourne l'analyse et les produits suggérés (prix du POS, à vérifier). */
    public static function analyze(int $convId): array
    {
        if (!self::enabled()) {
            throw new \DomainException('L\'assistant IA est désactivé dans les réglages WhatsApp.');
        }
        $db = Database::instance();
        $conv = WaInbox::find($convId) ?? throw new \DomainException('Conversation introuvable.');
        $msgs = array_reverse($db->fetchAll("SELECT direction, type, body, created_at FROM wa_messages WHERE conversation_id = ? AND type <> 'reaction' ORDER BY id DESC LIMIT 40", [$convId]));
        $lines = [];
        foreach ($msgs as $m) {
            $b = trim((string) $m['body']);
            if ($b === '' && $m['type'] === 'text') {
                continue;
            }
            $lines[] = '[' . substr((string) $m['created_at'], 0, 16) . '] ' . ($m['direction'] === 'in' ? 'CUSTOMER' : 'AGENCY') . ': '
                . ($m['type'] !== 'text' ? '(' . $m['type'] . ') ' : '') . mb_substr($b, 0, 1500);
        }
        if (!array_filter($msgs, static fn($m) => $m['direction'] === 'in')) {
            throw new \DomainException('Aucun message du client à analyser.');
        }
        $prompt = "Conversation (oldest first):\n" . implode("\n", $lines) . "\n\nAnalyse the customer's latest needs.";
        try {
            $jobId = AiJobs::dispatch(['operation' => 'text', 'prompt' => mb_substr($prompt, -11000), 'system' => self::system(), 'schema' => self::schema(),
                'max_tokens' => 2500, 'label' => 'WhatsApp — analyse conversation ' . $convId]);
            $view = AiJobs::view(AiJobs::run($jobId));
        } catch (AiException $e) {
            throw new \DomainException($e->getMessage());
        }
        if ($view['status'] !== 'succeeded' || !is_array($view['data'])) {
            throw new \DomainException('Analyse impossible : ' . ($view['error'] ?: 'réponse vide de l\'IA') . '.');
        }
        $a = $view['data'];
        $a['intent_label'] = self::INTENTS[$a['intent'] ?? ''] ?? 'Autre';
        $a['suggestions'] = self::suggest((array) ($a['items'] ?? []), $conv['customer_id'] ? (int) $conv['customer_id'] : null);
        $a['cost_mad'] = $view['est_cost_mad'];
        WaInbox::event($convId, 'ai', 'Analyse IA : ' . $a['intent_label']);
        return $a;
    }

    /** Produits du catalogue correspondant aux mots-clés, avec le prix du POS pour ce client. */
    public static function suggest(array $items, ?int $customerId): array
    {
        $db = Database::instance();
        $cid = $customerId ?: (int) $db->fetchColumn('SELECT id FROM customers WHERE is_walk_in = 1 ORDER BY id LIMIT 1');
        $out = [];
        foreach (array_slice($items, 0, 8) as $i => $it) {
            $kw = array_values(array_filter(array_map(static fn($k) => trim((string) $k), array_merge((array) ($it['keywords'] ?? []), [(string) ($it['product'] ?? '')])),
                static fn($k) => mb_strlen($k) >= 3));
            $products = [];
            if ($kw) {
                $conds = [];
                $params = [];
                foreach (array_slice($kw, 0, 5) as $k) {
                    $conds[] = '(p.name LIKE ? OR p.name_fr LIKE ? OR p.code LIKE ?)';
                    $like = '%' . addcslashes($k, '%_\\') . '%';
                    array_push($params, $like, $like, $like);
                }
                $products = $db->fetchAll('SELECT p.id, p.code, p.name, u.symbol AS unit, u.is_area FROM products p LEFT JOIN units u ON u.id = p.unit_id
                                            WHERE p.is_active = 1 AND p.deleted_at IS NULL AND (' . implode(' OR ', $conds) . ') ORDER BY p.name LIMIT 4', $params);
            }
            $prices = $cid ? PricingService::forProducts(array_column($products, 'id'), $cid) : [];
            foreach ($products as &$p) {
                $p['price'] = isset($prices[$p['id']]) ? round((float) $prices[$p['id']]['price'], 2) : null;
                $p['is_area'] = (int) ($p['is_area'] ?? 0) === 1;
            }
            $out[] = ['index' => $i, 'request' => $it, 'products' => $products];
        }
        return $out;
    }

    /**
     * Brouillon de devis (jamais envoyé automatiquement) à partir des lignes validées par l'agent.
     * $lines : [{product_id, quantity, width, height, description}]
     */
    public static function draftQuotation(int $convId, array $lines): int
    {
        $conv = WaInbox::find($convId) ?? throw new \DomainException('Conversation introuvable.');
        if (!$conv['customer_id']) {
            throw new \DomainException('Rattachez d\'abord la conversation à une fiche client.');
        }
        $items = [];
        foreach (array_slice($lines, 0, 20) as $l) {
            $pid = (int) ($l['product_id'] ?? 0);
            $qty = (float) ($l['quantity'] ?? 0);
            if ($pid <= 0 || $qty <= 0) {
                continue;
            }
            $item = ['type' => 'product', 'product_id' => $pid, 'quantity' => $qty];
            if ((float) ($l['width'] ?? 0) > 0 && (float) ($l['height'] ?? 0) > 0) {
                $item['width'] = round((float) $l['width'], 2);
                $item['height'] = round((float) $l['height'], 2);
            }
            if (trim((string) ($l['description'] ?? '')) !== '') {
                $item['description'] = mb_substr(trim((string) $l['description']), 0, 500);
            }
            $items[] = $item;
        }
        if (!$items) {
            throw new \DomainException('Choisissez au moins un produit avec une quantité.');
        }
        // Prix et remises du client calculés par les règles du POS (jamais par l'IA)
        $prices = PricingService::forProducts(array_column($items, 'product_id'), (int) $conv['customer_id']);
        foreach ($items as &$it) {
            $pr = $prices[$it['product_id']] ?? throw new \DomainException('Produit introuvable.');
            $it['unit_price'] = $pr['price'];
            $it['discount_percent'] = $pr['discount_percent'];
        }
        unset($it);
        $id = QuotationService::save(null, [
            'customer_id' => $conv['customer_id'], 'items' => $items, 'title' => 'Demande WhatsApp du ' . date('d/m/Y'),
            'internal_notes' => 'Brouillon préparé depuis la messagerie WhatsApp (assistant IA). Prix calculés par les règles du POS : à vérifier par un agent avant envoi.',
        ]);
        WaInbox::linkDocument($convId, 'quotation', $id);
        WaInbox::event($convId, 'quotation', 'Brouillon de devis créé (assistant)');
        return $id;
    }
}
