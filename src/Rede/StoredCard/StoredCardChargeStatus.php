<?php

declare(strict_types=1);

namespace RedeOAuth\StoredCard;

enum StoredCardChargeStatus: string
{
    case APPROVED = 'Approved';
    case REJECTED = 'Denied';
    case CANCELLED = 'Canceled';
    case PENDING = 'Pending';
}
