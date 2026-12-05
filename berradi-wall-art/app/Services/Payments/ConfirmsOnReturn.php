<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Core\Request;

/**
 * Gateways able to confirm a payment when the customer comes back, by asking the provider's API
 * server-to-server (never by trusting the browser's parameters).
 */
interface ConfirmsOnReturn
{
    /**
     * @param array<string,mixed> $order
     * @return array{verified:bool,approved:bool,order_number?:string,amount?:string,transaction_id?:string,raw?:array<string,mixed>,error?:string}|null null = nothing to check
     */
    public function confirmReturn(Request $request, array $order): ?array;
}
