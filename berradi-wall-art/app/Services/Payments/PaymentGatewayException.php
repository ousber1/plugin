<?php

declare(strict_types=1);

namespace App\Services\Payments;

/** The provider refused or could not start a payment (shown to the customer as a simple "try again" message). */
final class PaymentGatewayException extends \RuntimeException
{
}
