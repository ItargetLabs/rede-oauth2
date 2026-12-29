<?php

declare(strict_types=1);

namespace RedeOAuth\StoredCard;

use Exception;

/**
 * A Rede não confirmou se cobrou. Consulte pela referência; nunca cobre de novo com outra. Não estende HttpException
 * de propósito: nela, nada foi cobrado.
 */
final class UnknownChargeResultException extends Exception
{
    public function __construct(
        public readonly string $reference,
        string $reason,
        public readonly ?string $returnCode = null
    ) {
        parent::__construct(sprintf('Resultado desconhecido da cobrança %s: %s', $reference, $reason));
    }
}
