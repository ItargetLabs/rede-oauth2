<?php

declare(strict_types=1);

namespace RedeOAuth\StoredCard;

final class StoredCardCharge
{
    private const SUCCESS = '00';

    /**
     * @param int $amount em centavos
     */
    public function __construct(
        public readonly string $tid,
        public readonly StoredCardChargeStatus $status,
        public readonly int $amount,
        public readonly ?string $reference,
        public readonly ?string $nsu,
        public readonly ?string $authorizationCode,
        public readonly ?string $returnCode,
        public readonly ?string $returnMessage
    ) {
    }

    /**
     * Resposta da criação: não traz o status, só o código de retorno.
     *
     * @param array<string, mixed> $data
     */
    public static function fromCreation(array $data): self
    {
        return self::fromData(
            $data,
            ($data['returnCode'] ?? null) === self::SUCCESS
                ? StoredCardChargeStatus::APPROVED
                : StoredCardChargeStatus::REJECTED
        );
    }

    /**
     * Status que não conhecemos fica pendente, nunca recusado: recusado libera cobrar de novo.
     *
     * @param array<string, mixed> $authorization
     */
    public static function fromQuery(array $authorization): self
    {
        return self::fromData(
            $authorization,
            StoredCardChargeStatus::tryFrom((string) ($authorization['status'] ?? ''))
                ?? StoredCardChargeStatus::PENDING
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function fromData(array $data, StoredCardChargeStatus $status): self
    {
        $brand = is_array($data['brand'] ?? null) ? $data['brand'] : [];

        return new self(
            tid: (string) $data['tid'],
            status: $status,
            amount: (int) ($data['amount'] ?? 0),
            reference: self::text($data['reference'] ?? null),
            nsu: self::text($data['nsu'] ?? null),
            authorizationCode: self::text($data['authorizationCode'] ?? $brand['authorizationCode'] ?? null),
            returnCode: self::text($data['returnCode'] ?? null),
            returnMessage: self::text($data['returnMessage'] ?? null)
        );
    }

    private static function text(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }
}
