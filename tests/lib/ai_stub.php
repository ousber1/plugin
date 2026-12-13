<?php
/**
 * Doublure de test des API des fournisseurs d'IA (OpenAI Images, Anthropic Messages, Replicate,
 * remove.bg) pour les tests automatisés UNIQUEMENT : jamais utilisée par l'application.
 * Reproduit les formes de requête et de réponse documentées et refuse les requêtes mal formées,
 * pour vérifier que les pilotes parlent correctement à chaque API. Journal : storage/ai_stub.log.
 * Lancement : php -S 127.0.0.1:8098 tests/lib/ai_stub.php
 */
declare(strict_types=1);

const KEY = 'test-key-123456';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];
$h = array_change_key_case(getallheaders(), CASE_LOWER);
$raw = file_get_contents('php://input');
$log = __DIR__ . '/../../storage/ai_stub.log';
file_put_contents($log, json_encode(['m' => $method, 'p' => $path, 'h' => array_intersect_key($h, array_flip(['authorization', 'x-api-key', 'anthropic-beta', 'anthropic-version', 'content-type', 'prefer'])),
    'body' => str_contains($h['content-type'] ?? '', 'json') ? json_decode($raw, true) : array_keys($_POST + $_FILES)]) . "\n", FILE_APPEND);

function out(int $status, $data, string $type = 'application/json', array $headers = []): never {
    http_response_code($status);
    header('Content-Type: ' . $type);
    foreach ($headers as $k => $v) { header($k . ': ' . $v); }
    echo is_string($data) ? $data : json_encode($data);
    exit;
}
function png(int $w, int $h, bool $alpha = false, array $rgb = [40, 120, 200]): string {
    $im = imagecreatetruecolor($w, $h);
    if ($alpha) { imagesavealpha($im, true); imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127)); }
    else { imagefill($im, 0, 0, imagecolorallocate($im, 245, 240, 230)); }
    imagefilledellipse($im, intdiv($w, 2), intdiv($h, 2), intdiv($w, 2), intdiv($h, 2), imagecolorallocate($im, ...$rgb));
    ob_start(); imagepng($im); imagedestroy($im); return ob_get_clean();
}
function bearer(array $h): bool { return ($h['authorization'] ?? '') === 'Bearer ' . KEY; }

/* ---------------- WhatsApp Cloud API (Graph) ---------------- */
if (preg_match('#^/(v\d{2}\.\d|wa-media)/#', (string) $path)) {
    require __DIR__ . '/wa_stub.php';
}

/* ---------------- OpenAI ---------------- */
if ($path === '/v1/models' && !isset($h['anthropic-version'])) {
    bearer($h) ?: out(401, ['error' => ['message' => 'Incorrect API key provided']]);
    out(200, ['object' => 'list', 'data' => [['id' => 'gpt-image-2'], ['id' => 'gpt-image-1.5'], ['id' => 'gpt-4.1']]]);
}
if ($path === '/v1/images/generations' || $path === '/v1/images/edits') {
    bearer($h) ?: out(401, ['error' => ['message' => 'Incorrect API key provided']]);
    $b = json_decode($raw, true);
    if (!is_array($b) || empty($b['model']) || empty($b['prompt'])) { out(400, ['error' => ['message' => 'Missing required parameter: prompt']]); }
    if (!str_starts_with($b['model'], 'gpt-image')) { out(404, ['error' => ['message' => 'The model does not exist']]); }
    if (!in_array($b['size'] ?? 'auto', ['auto', '1024x1024', '1536x1024', '1024x1536'], true)) { out(400, ['error' => ['message' => 'Invalid size']]); }
    if (isset($b['response_format'])) { out(400, ['error' => ['message' => 'response_format is not supported for GPT Image models']]); }
    if ($path === '/v1/images/edits') {
        if (empty($b['images'][0]['image_url']) || !str_starts_with($b['images'][0]['image_url'], 'data:image/')) { out(400, ['error' => ['message' => 'images[0].image_url required']]); }
        if (isset($b['input_fidelity']) && str_starts_with($b['model'], 'gpt-image-2')) { out(400, ['error' => ['message' => 'input_fidelity is not supported for gpt-image-2']]); }
    }
    [$w, $hh] = ($b['size'] ?? 'auto') === 'auto' ? [1024, 1024] : array_map('intval', explode('x', $b['size']));
    $n = (int) ($b['n'] ?? 1);
    $data = [];
    for ($i = 0; $i < $n; $i++) { $data[] = ['b64_json' => base64_encode(png($w, $hh, ($b['background'] ?? '') === 'transparent', [40 + 50 * $i, 120, 200]))]; }
    out(200, ['created' => time(), 'model' => $b['model'], 'data' => $data, 'output_format' => 'png',
        'usage' => ['input_tokens' => 50, 'output_tokens' => 4160 * $n, 'total_tokens' => 50 + 4160 * $n, 'input_tokens_details' => ['text_tokens' => 50, 'image_tokens' => 0]]]);
}

/* ---------------- Anthropic ---------------- */
function anthropicKey(array $h): bool { return ($h['x-api-key'] ?? '') === KEY || ($h['authorization'] ?? '') === 'Bearer ' . KEY; }
if ($path === '/v1/models' && isset($h['anthropic-version'])) {
    anthropicKey($h) ?: out(401, ['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']]);
    out(200, ['data' => [['type' => 'model', 'id' => 'claude-opus-5-5', 'display_name' => 'Claude Opus 5.5', 'created_at' => '2026-01-01T00:00:00Z']], 'has_more' => false, 'first_id' => 'claude-opus-5-5', 'last_id' => 'claude-opus-5-5']);
}
if ($path === '/v1/messages') {
    anthropicKey($h) ?: out(401, ['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']]);
    isset($h['anthropic-version']) ?: out(400, ['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'anthropic-version header required']]);
    $b = json_decode($raw, true);
    if (empty($b['model']) || empty($b['max_tokens']) || empty($b['messages'])) { out(400, ['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'missing field']]); }
    if (isset($b['thinking']['budget_tokens']) || isset($b['temperature'])) { out(400, ['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'unsupported parameter']]); }
    if (isset($b['fallbacks']) && !str_contains($h['anthropic-beta'] ?? '', 'server-side-fallback-2026-07-01')) { out(400, ['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'fallbacks requires beta header']]); }
    $prompt = (string) ($b['messages'][0]['content'] ?? '');
    if (str_contains($prompt, 'REFUSE')) {
        out(200, ['id' => 'msg_x', 'type' => 'message', 'role' => 'assistant', 'model' => $b['model'], 'content' => [], 'stop_reason' => 'refusal', 'stop_sequence' => null,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 0]]);
    }
    $schema = $b['output_config']['format']['schema'] ?? null;
    $ar = str_contains($prompt, 'Moroccan Darija') || str_contains($prompt, 'Modern Standard Arabic');
    if ($schema && isset($schema['properties']['variants'])) {
        preg_match('/Write (\d+)/', $prompt, $m);
        $v = [];
        for ($i = 1; $i <= (int) ($m[1] ?? 3); $i++) {
            $v[] = $ar ? ['headline' => 'عرض خاص ' . $i, 'body' => 'طباعة احترافية بجودة عالية في الدار البيضاء.', 'cta' => 'اتصل بنا [téléphone]', 'hashtags' => ['#طباعة']]
                       : ['headline' => 'Offre spéciale ' . $i, 'body' => 'Impression professionnelle de qualité à Casablanca.', 'cta' => 'Appelez-nous au [téléphone]', 'hashtags' => ['#impression']];
        }
        $text = json_encode(['variants' => $v], JSON_UNESCAPED_UNICODE);
    } elseif ($schema && isset($schema['properties']['intent'])) {
        $text = json_encode(['intent' => 'quote_request', 'language' => 'darija', 'summary' => 'Le client veut 500 cartes de visite et une bâche 200×100 cm.',
            'urgency' => 'normal', 'items' => [['product' => 'Cartes de visite', 'quantity' => 500, 'width_cm' => 8.5, 'height_cm' => 5.5, 'material' => 'couché 350 g', 'finishing' => 'pelliculage mat', 'keywords' => ['carte', 'visite']],
            ['product' => 'Bâche', 'quantity' => 1, 'width_cm' => 200, 'height_cm' => 100, 'material' => 'bâche 440 g', 'finishing' => 'oeillets', 'keywords' => ['bâche']]],
            'deadline' => 'samedi', 'missing_info' => ['recto-verso ?'], 'suggested_reply' => 'Merci ! Nous préparons votre devis, il vous sera envoyé après vérification.'], JSON_UNESCAPED_UNICODE);
    } elseif ($schema && isset($schema['properties']['palette'])) {
        $text = json_encode(['names' => [['name' => 'Atlas Print', 'rationale' => 'Ancrage marocain']], 'palette' => [['name' => 'Bleu Majorelle', 'hex' => '#2F4BA0', 'role' => 'principale']],
            'typography' => [['role' => 'titres', 'font' => 'Cairo', 'reason' => 'latin + arabe']], 'taglines' => ['Imprimer vos idées'], 'concept' => 'Concept', 'logo_prompts' => ['Flat vector mark of an atlas mountain']], JSON_UNESCAPED_UNICODE);
    } else {
        $text = 'Texte libre';
    }
    out(200, ['id' => 'msg_01', 'type' => 'message', 'role' => 'assistant', 'model' => $b['model'], 'content' => [['type' => 'text', 'text' => $text]],
        'stop_reason' => 'end_turn', 'stop_sequence' => null, 'usage' => ['input_tokens' => 812, 'output_tokens' => 431]]);
}

/* ---------------- Replicate ---------------- */
$base = 'http://' . $_SERVER['HTTP_HOST'];
if (str_starts_with($path, '/v1/') && preg_match('#^/v1/(files|predictions|account|models/[^/]+/[^/]+)#', $path)) {
    bearer($h) ?: out(401, ['title' => 'Unauthenticated', 'detail' => 'You did not pass a valid authentication token', 'status' => 401]);
}
if ($path === '/v1/account') { out(200, ['type' => 'user', 'username' => 'hoc-test']); }
if ($path === '/v1/files' && $method === 'POST') {
    if (empty($_FILES['content']['tmp_name'])) { out(400, ['detail' => 'content is required']); }
    $id = bin2hex(random_bytes(6));
    copy($_FILES['content']['tmp_name'], sys_get_temp_dir() . '/stub-' . $id);
    out(201, ['id' => $id, 'urls' => ['get' => $base . '/v1/files/' . $id . '/download']]);
}
if (preg_match('#^/v1/models/([^/]+)/([^/]+)$#', $path, $m)) {
    out(200, ['owner' => $m[1], 'name' => $m[2], 'latest_version' => ['id' => 'abc123' . strlen($m[2])]]);
}
if ($path === '/v1/predictions' && $method === 'POST') {
    $b = json_decode($raw, true);
    if (empty($b['version']) || empty($b['input'])) { out(422, ['detail' => 'version and input required']); }
    $url = reset($b['input']);
    $id = 'p' . bin2hex(random_bytes(5));
    file_put_contents(sys_get_temp_dir() . '/stub-pred-' . $id, json_encode($b));
    out(201, ['id' => $id, 'status' => 'starting', 'urls' => ['get' => $base . '/v1/predictions/' . $id]]);
}
if (preg_match('#^/v1/predictions/(p[a-f0-9]+)$#', $path, $m)) {
    $b = json_decode((string) @file_get_contents(sys_get_temp_dir() . '/stub-pred-' . $m[1]), true);
    $scale = (int) ($b['input']['scale'] ?? 2);
    out(200, ['id' => $m[1], 'status' => 'succeeded', 'output' => $base . '/delivery/' . $m[1] . '-' . $scale . '.png', 'metrics' => ['predict_time' => 3.25]]);
}
if (preg_match('#^/delivery/p[a-f0-9]+-(\d+)\.png$#', $path, $m)) {
    out(200, png(256 * (int) $m[1], 256 * (int) $m[1]), 'image/png');
}

/* ---------------- remove.bg ---------------- */
if ($path === '/v1.0/account') {
    ($h['x-api-key'] ?? '') === KEY ?: out(403, ['errors' => [['title' => 'Authorization failed', 'code' => 'auth_failed']]]);
    out(200, ['data' => ['attributes' => ['credits' => ['total' => 42]]]]);
}
if ($path === '/v1.0/removebg') {
    ($h['x-api-key'] ?? '') === KEY ?: out(403, ['errors' => [['title' => 'Authorization failed', 'code' => 'auth_failed']]]);
    if (empty($_FILES['image_file']['tmp_name'])) { out(400, ['errors' => [['title' => 'No image given']]]); }
    [$w, $hh] = getimagesize($_FILES['image_file']['tmp_name']);
    out(200, png($w, $hh, true), 'image/png', ['X-Credits-Charged' => '1', 'X-Width' => (string) $w, 'X-Height' => (string) $hh]);
}

out(404, ['error' => ['message' => 'stub: unknown route ' . $method . ' ' . $path]]);
