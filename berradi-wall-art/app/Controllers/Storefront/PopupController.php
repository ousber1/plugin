<?php

declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Controller;
use App\Core\Response;
use App\Services\Marketing\Popups;

/**
 * Popup counters (view / click / close), sent by the browser. Anonymous: no visitor data is stored.
 */
final class PopupController extends Controller
{
    public function event(string $id, string $event): Response
    {
        $ok = ctype_digit($id) && in_array($event, ['view', 'click', 'close'], true) && Popups::record((int) $id, $event);
        return $this->json(['ok' => $ok], $ok ? 200 : 404);
    }
}
