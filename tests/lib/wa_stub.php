<?php
/**
 * Doublure de test de l'API WhatsApp Cloud (Graph API de Meta) pour les tests automatisés UNIQUEMENT.
 * Incluse par tests/lib/ai_stub.php pour les chemins /vXX.X/… et /wa-media/….
 * Reproduit les formes de requêtes/réponses documentées et refuse les requêtes mal formées.
 * Déclencheurs dans le texte envoyé : FAIL429 → 429 (130429, réessayable), FAIL400 → 400 (131047).
 */
declare(strict_types=1);

const WA_TOKEN = 'wa-test-token';
const WA_PNID = '109876543210';
const WA_WABA = '209876543210';

$waBase = 'http://' . $_SERVER['HTTP_HOST'];
($h['authorization'] ?? '') === 'Bearer ' . WA_TOKEN
    ?: out(401, ['error' => ['message' => 'Invalid OAuth access token.', 'type' => 'OAuthException', 'code' => 190]]);

if (str_starts_with($path, '/wa-media/')) {
    out(200, png(64, 48), 'image/png');
}
if (!preg_match('#^/v\d+\.\d+/([^/]+)(?:/([a-z_]+))?$#', $path, $m)) {
    out(404, ['error' => ['message' => 'Unknown path', 'code' => 100]]);
}
[$node, $edge] = [$m[1], $m[2] ?? ''];
$sendErr = static fn(int $st, int $code, string $msg) => out($st, ['error' => ['message' => $msg, 'type' => 'OAuthException', 'code' => $code,
    'error_data' => ['messaging_product' => 'whatsapp', 'details' => $msg], 'fbtrace_id' => 'Atest']]);

if (ctype_digit($node) && $edge === 'messages' && $method === 'POST') {
    str_contains($h['content-type'] ?? '', 'application/json') ?: $sendErr(400, 100, 'Content-Type must be application/json');
    $b = json_decode($raw, true);
    ($b['messaging_product'] ?? '') === 'whatsapp' ?: $sendErr(400, 100, 'messaging_product is required');
    if (($b['status'] ?? '') === 'read') {
        isset($b['message_id']) ?: $sendErr(400, 100, 'message_id required');
        out(200, ['success' => true]);
    }
    $type = (string) ($b['type'] ?? '');
    preg_match('/^\d{8,15}$/', (string) ($b['to'] ?? '')) ?: $sendErr(400, 100, 'Invalid parameter: to');
    in_array($type, ['text', 'image', 'document', 'video', 'audio', 'template', 'sticker', 'reaction'], true) ?: $sendErr(400, 100, 'Invalid type');
    isset($b[$type]) ?: $sendErr(400, 100, 'Missing object ' . $type);
    if ($type === 'text') {
        trim((string) ($b['text']['body'] ?? '')) !== '' ?: $sendErr(400, 100, 'text.body required');
        str_contains($b['text']['body'], 'FAIL429') && $sendErr(429, 130429, 'Rate limit hit');
        str_contains($b['text']['body'], 'FAIL400') && $sendErr(400, 131047, 'Re-engagement message');
    }
    if (in_array($type, ['image', 'document', 'video', 'audio'], true)) {
        (isset($b[$type]['id']) || isset($b[$type]['link'])) ?: $sendErr(400, 100, 'media id or link required');
    }
    if ($type === 'template') {
        (isset($b['template']['name'], $b['template']['language']['code'])) ?: $sendErr(400, 100, 'template name/language required');
        $b['template']['name'] === 'missing_tpl' && $sendErr(404, 132001, 'Template name does not exist in the translation');
    }
    out(200, ['messaging_product' => 'whatsapp', 'contacts' => [['input' => $b['to'], 'wa_id' => $b['to']]],
        'messages' => [['id' => 'wamid.OUT' . strtoupper(bin2hex(random_bytes(8)))]]]);
}
if (ctype_digit($node) && $edge === 'media' && $method === 'POST') {
    (($_POST['messaging_product'] ?? '') === 'whatsapp' && isset($_FILES['file']) && $_FILES['file']['error'] === 0 && ($_POST['type'] ?? '') !== '')
        ?: $sendErr(400, 100, 'file, type and messaging_product required');
    out(200, ['id' => 'MEDIAUP' . random_int(1000, 9999)]);
}
if (ctype_digit($node) && $edge === '' && $method === 'GET') {
    out(200, ['display_phone_number' => '+212 5 22 00 00 00', 'verified_name' => 'HO Creative Test', 'quality_rating' => 'GREEN', 'id' => WA_PNID]);
}
if (ctype_digit($node) && $edge === 'message_templates' && $method === 'GET') {
    $page2 = isset($_GET['after']);
    $tpl = static fn($n, $lang, $st, $body, $cat = 'UTILITY') => ['id' => 't' . crc32($n . $lang), 'name' => $n, 'language' => $lang, 'status' => $st, 'category' => $cat,
        'components' => [['type' => 'BODY', 'text' => $body]]];
    $data = $page2
        ? [$tpl('order_ready', 'fr', 'APPROVED', 'Bonjour {{1}}, votre commande {{2}} est prête.'), $tpl('promo_rejected', 'fr', 'REJECTED', 'Promo {{1}}', 'MARKETING')]
        : [$tpl('hello_world', 'en_US', 'APPROVED', 'Hello World'), $tpl('relance_devis', 'fr', 'APPROVED', 'Bonjour {{1}}, avez-vous pu consulter le devis {{2}} ?'),
           $tpl('rappel_paiement', 'fr', 'APPROVED', 'Bonjour {{1}}, il reste {{2}} à régler.')];
    out(200, ['data' => $data, 'paging' => $page2 ? ['cursors' => []] : ['cursors' => ['after' => 'X'], 'next' => $waBase . $path . '?after=X&limit=100']]);
}
if ($method === 'GET' && $edge === '' && preg_match('/^MEDIA/', $node)) {
    out(200, ['messaging_product' => 'whatsapp', 'url' => $waBase . '/wa-media/' . $node, 'mime_type' => 'image/png',
        'sha256' => hash('sha256', png(64, 48)), 'file_size' => strlen(png(64, 48)), 'id' => $node]);
}
out(404, ['error' => ['message' => 'Unsupported request', 'code' => 100]]);
