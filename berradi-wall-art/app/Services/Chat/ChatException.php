<?php

declare(strict_types=1);

namespace App\Services\Chat;

/** A message the visitor or the team can read (empty message, too many conversations…). */
final class ChatException extends \RuntimeException
{
}
