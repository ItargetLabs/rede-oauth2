<?php

declare(strict_types=1);

namespace RedeOAuth\StoredCard;

use InvalidArgumentException;
use SensitiveParameter;

/**
 * Cobrança com cartão guardado no Cofre de Cartões, sem número, validade nem código de segurança.
 */
final class StoredCardChargeRequest
{
    private const MAX_REFERENCE_LENGTH = 50;
    private const MAX_INSTALLMENTS = 12;

    /** Compra feita pela própria pessoa com o cartão guardado (credentialId da tabela da Rede). */
    public const CREDENTIAL_CARD_ON_FILE = '01';

    /**
     * @param string $reference única por cobrança: a Rede recusa repetida, e é por ela que se consulta o resultado
     * @param int $amount em centavos
     */
    public function __construct(
        #[SensitiveParameter]
        public readonly string $cardToken,
        public readonly string $reference,
        public readonly int $amount,
        public readonly int $installments = 1,
        public readonly string $credentialId = self::CREDENTIAL_CARD_ON_FILE
    ) {
        if ($cardToken === '') {
            throw new InvalidArgumentException('Informe o token do cartão');
        }
        if (preg_match('/^[a-zA-Z0-9]{1,' . self::MAX_REFERENCE_LENGTH . '}$/D', $reference) !== 1) {
            throw new InvalidArgumentException('A referência deve ter de 1 a 50 letras ou números');
        }
        if ($amount <= 0) {
            throw new InvalidArgumentException('O valor deve ser maior que zero');
        }
        if ($installments < 1 || $installments > self::MAX_INSTALLMENTS) {
            throw new InvalidArgumentException('A Rede aceita de 1 a 12 parcelas');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'capture' => true,
            'kind' => 'credit',
            'reference' => $this->reference,
            'amount' => $this->amount,
            'cardToken' => $this->cardToken,
            'storageCard' => '2',
            'transactionCredentials' => ['credentialId' => $this->credentialId],
        ];

        return $this->installments > 1 ? $data + ['installments' => $this->installments] : $data;
    }
}
