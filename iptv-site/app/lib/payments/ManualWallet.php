<?php
declare(strict_types=1);

namespace App\Payments;

/** Direct wallet transfer: customer pays to a configured address and submits a TXID; staff confirm. */
final class ManualWallet
{
    /** @return array<int,array{0:string,1:string}> [label, address] with an address set */
    public static function wallets(): array
    {
        return array_values(array_filter(\App\Settings::lines('manual_wallets'), static fn($w) => $w[1] !== ''));
    }
}
