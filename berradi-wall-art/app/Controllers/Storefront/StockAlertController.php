<?php

declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Controller;
use App\Core\Response;
use App\Services\Sales\StockAlerts;

/** v3.3 "Prévenez-moi" on out-of-stock products. */
final class StockAlertController extends Controller
{
    public function subscribe(): Response
    {
        $status = StockAlerts::enabled()
            ? StockAlerts::subscribe((int) $this->request->input('product_id', 0), mb_substr($this->request->str('email'), 0, 191), locale())
            : 'not_out';
        $ok = in_array($status, ['ok', 'exists'], true);
        $message = __('stock.msg_' . $status);
        if ($this->request->isAjax()) {
            return $this->json(['ok' => $ok, 'message' => $message], $ok ? 200 : 422);
        }
        $this->flash($ok ? 'success' : 'danger', $message);
        return $this->back();
    }
}
