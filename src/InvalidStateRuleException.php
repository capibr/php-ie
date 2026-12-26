<?php

declare(strict_types=1);

namespace Capibr\Ie;

use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Exceptions\ValidationException;

/**
 * Lançada por {@see Ie} (construtor e {@see Ie::generate()}) quando o estado não nomeia
 * uma UF brasileira. Sempre carrega {@see ReasonCode::UnknownUf}.
 *
 * Estende {@see ValidationException}, então um só `catch` a trata junto com todos os
 * outros erros de validação.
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
