<?php
declare(strict_types=1);

namespace App\Payments;

/** Registry of enabled crypto payment methods. */
final class Gateway
{
    /** @return array<string,string> slug => label */
    public static function enabled(): array
    {
        $out = [];
        if (setting('pay_nowpayments') === '1' && setting('nowp_api_key') && setting('nowp_ipn_secret')) {
            $out['nowpayments'] = 'Crypto (NOWPayments) — BTC, USDT, ETH, LTC and 100+ coins';
        }
        if (setting('pay_btcpay') === '1' && setting('btcpay_url') && setting('btcpay_store') && setting('btcpay_api_key') && setting('btcpay_webhook_secret')) {
            $out['btcpay'] = 'Bitcoin / Lightning (BTCPay Server)';
        }
        if (setting('pay_manual') === '1' && ManualWallet::wallets()) {
            $out['manual'] = 'Direct wallet transfer (confirmed by our team)';
        }
        return $out;
    }
}
