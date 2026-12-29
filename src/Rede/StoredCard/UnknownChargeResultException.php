<?php

declare(strict_types=1);

namespace RedeOAuth\StoredCard;

use RedeOAuth\Http\HttpException;

/**
 * A Rede não confirmou se cobrou. Consulte pela referência; nunca cobre de novo com outra.
 */
class UnknownChargeResultException extends HttpException
{
}
