<?php

declare(strict_types=1);

namespace Capibr\Ie;

use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Exceptions\ValidationException;

/**
 * Thrown by {@see Ie} (constructor and {@see Ie::generate()}) when the state does
 * not name a Brazilian UF. Always carries {@see ReasonCode::UnknownUf}.
 *
 * It extends {@see ValidationException}, so a single `catch` handles it with every
 * other validation error.
 *
 * @api
 */
class InvalidStateRuleException extends ValidationException
{
    public function __construct(string $document = 'ie', string $normalized = '')
    {
        parent::__construct($document, ReasonCode::UnknownUf, $normalized);
    }
}
