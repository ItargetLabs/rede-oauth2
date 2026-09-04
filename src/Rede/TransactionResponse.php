<?php

declare(strict_types=1);

namespace RedeOAuth;

/**
 * Representa a resposta de uma transação
 */
class TransactionResponse
{
    private ?string $tid = null;
    private ?string $reference = null;
    private ?int $amount = null;
    private ?Authorization $authorization = null;
    private ?ThreeDSecureResponse $threeDSecure = null;
    private ?string $returnCode = null;
    private ?string $refundId = null;
    private ?string $returnMessage = null;
    private ?string $dateTime = null;
    private ?int $installments = null;
    private ?string $cardBin = null;
    private ?string $last4 = null;
    private ?string $brandName = null;
    private ?string $brandMessage = null;
    private ?string $brandReturnCode = null;
    private ?string $brandReturnMessage = null;

    /** @var array<string, mixed> */
    private array $rawData;

    public function __construct(array $data)
    {
        $this->rawData = $data;

        if (isset($data['authorization']) && is_array($data['authorization'])) {
            $authData = $data['authorization'];
            $this->tid = $authData['tid'] ?? null;
            $this->reference = $authData['reference'] ?? null;
            $this->amount = isset($authData['amount']) ? (int) $authData['amount'] : null;
            $this->returnCode = $authData['returnCode'] ?? null;
            $this->returnMessage = $authData['returnMessage'] ?? null;
            $this->dateTime = $authData['dateTime'] ?? null;
            $this->installments = isset($authData['installments']) ? (int) $authData['installments'] : null;
            $this->cardBin = $authData['cardBin'] ?? null;
            $this->last4 = $authData['last4'] ?? null;

            $this->authorization = new Authorization($authData);
        } else {
            $this->tid = $data['tid'] ?? null;
            $this->reference = $data['reference'] ?? null;
            $this->amount = isset($data['amount']) ? (int) $data['amount'] : null;
            $this->refundId = isset($data['refundId']) ? (string) $data['refundId'] : null;
            $this->returnCode = $data['returnCode'] ?? null;
            $this->returnMessage = $data['returnMessage'] ?? null;
            $this->dateTime = $data['dateTime'] ?? null;
            $this->installments = isset($data['installments']) ? (int) $data['installments'] : null;
            $this->cardBin = $data['cardBin'] ?? null;
            $this->last4 = $data['last4'] ?? null;

            $authorizationData = [
                'tid' => $data['tid'] ?? null,
                'nsu' => $data['nsu'] ?? null,
                'authorizationCode' => $data['authorizationCode'] ?? null,
                'returnCode' => $data['returnCode'] ?? null,
                'returnMessage' => $data['returnMessage'] ?? null,
                'status' => $this->determineStatus($data['returnCode'] ?? null),
            ];
            $this->authorization = new Authorization($authorizationData);
        }

        if (isset($data['threeDSecure'])) {
            $this->threeDSecure = new ThreeDSecureResponse($data['threeDSecure']);
        }

        $brandData = $this->extractBrandData($data);
        $this->brandName = $brandData['name'] ?? $data['brandName'] ?? null;
        $this->brandReturnCode = isset($brandData['returnCode']) ? (string) $brandData['returnCode'] : null;
        $this->brandReturnMessage = isset($brandData['returnMessage']) ? (string) $brandData['returnMessage'] : null;
        $this->brandMessage = $brandData['message'] ?? $this->brandReturnMessage ?? $data['brandMessage'] ?? null;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function extractBrandData(array $data): array
    {
        if (isset($data['brand']) && is_array($data['brand'])) {
            return $data['brand'];
        }

        if (
            isset($data['authorization'])
            && is_array($data['authorization'])
            && isset($data['authorization']['brand'])
            && is_array($data['authorization']['brand'])
        ) {
            return $data['authorization']['brand'];
        }

        return [];
    }

    /**
     * Determina o status baseado no returnCode
     */
    private function determineStatus(?string $returnCode): string
    {
        if ($returnCode === null) {
            return '';
        }

        // Código 00 significa sucesso/aprovado
        if ($returnCode === '00') {
            return 'Approved';
        }

        // Outros códigos podem ser mapeados conforme necessário
        return 'Pending';
    }

    public function getTid(): ?string
    {
        return $this->tid;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function getAmount(): ?int
    {
        return $this->amount;
    }

    public function getAuthorization(): ?Authorization
    {
        return $this->authorization;
    }

    public function getThreeDSecure(): ?ThreeDSecureResponse
    {
        return $this->threeDSecure;
    }

    public function getReturnCode(): ?string
    {
        return $this->returnCode;
    }

    public function getReturnMessage(): ?string
    {
        return $this->returnMessage;
    }

    public function getDateTime(): ?string
    {
        return $this->dateTime;
    }

    public function getInstallments(): ?int
    {
        return $this->installments;
    }

    public function getCardBin(): ?string
    {
        return $this->cardBin;
    }

    public function getLast4(): ?string
    {
        return $this->last4;
    }

    public function getRefundId(): ?string
    {
        return $this->refundId;
    }

    public function getBrandName(): ?string
    {
        return $this->brandName ?? SensitiveDataSanitizer::detectBrand($this->cardBin);
    }

    public function getBrandMessage(): ?string
    {
        return $this->brandMessage;
    }

    public function getBrandReturnCode(): ?string
    {
        return $this->brandReturnCode;
    }

    public function getBrandReturnMessage(): ?string
    {
        return $this->brandReturnMessage;
    }

    public function getMessagePt(): ?string
    {
        return ReturnMessageTranslator::translate(
            $this->returnCode,
            $this->returnMessage,
            ReturnMessageTranslator::CONTEXT_TRANSACTION,
            $this->brandReturnMessage ?? $this->brandMessage,
            $this->brandReturnCode
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getRawData(): array
    {
        return $this->rawData;
    }

    /**
     * Retorna os dados da resposta sem informações sensíveis.
     *
     * @return array<string, mixed>
     */
    public function toSafeArray(): array
    {
        $data = [
            'tid' => $this->tid,
            'reference' => $this->reference,
            'amount' => $this->amount,
            'returnCode' => $this->returnCode,
            'returnMessage' => $this->returnMessage,
            'message_pt' => $this->getMessagePt(),
            'dateTime' => $this->dateTime,
            'installments' => $this->installments,
            'cardBin' => $this->cardBin,
            'last4' => $this->last4,
            'refundId' => $this->refundId,
            'brand' => ReturnMessageTranslator::toBrandFields(
                $this->getBrandName(),
                $this->brandMessage,
                $this->brandReturnCode,
                $this->brandReturnMessage
            ),
        ];

        if ($this->authorization !== null) {
            $data['authorization'] = $this->authorization->toSafeArray();
        }

        if ($this->threeDSecure !== null) {
            $data['threeDSecure'] = $this->threeDSecure->toSafeArray();
        }

        return array_filter(
            $data,
            static fn (mixed $value): bool => $value !== null
        );
    }
}
