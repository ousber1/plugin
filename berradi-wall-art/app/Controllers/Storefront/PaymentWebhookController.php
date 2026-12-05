<?php

declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Logger;
use App\Core\Response;
use App\Services\Payments\PaymentRegistry;
use App\Services\Payments\PaymentService;

/**
 * Server-to-server notifications from online payment providers (no session, no CSRF: the provider's
 * signature is the authentication). Only a verified AND approved notification records a payment;
 * retries of the same transaction are idempotent.
 */
final class PaymentWebhookController extends Controller
{
    public function handle(string $provider): Response
    {
        $gateway = PaymentRegistry::gateway($provider);
        if ($gateway === null) {
            throw new HttpException(404);
        }
        $result = $gateway->verifyCallback($this->request);
        if (!$result['verified']) {
            Logger::warning('Rejected payment callback', ['provider' => $provider, 'ip' => $this->request->ip(), 'reason' => $result['error'] ?? '']);
            return $this->text($gateway->reply(false, false), 400);
        }
        $outcome = PaymentService::applyGatewayResult($provider, $result);
        if ($outcome === 'unknown_order' || $outcome === 'bad_amount') {
            return $this->text($gateway->reply(false, false), $outcome === 'unknown_order' ? 404 : 400);
        }
        if ($outcome === 'declined') {
            return $this->text($gateway->reply(true, false));
        }
        return $this->text($gateway->reply(true, true));
    }

    private function text(string $body, int $status = 200): Response
    {
        return (new Response($body, $status))->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
