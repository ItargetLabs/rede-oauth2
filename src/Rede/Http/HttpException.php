<?php

declare(strict_types=1);

namespace RedeOAuth\Http;

use Exception;
use RedeOAuth\ReturnMessageTranslator;
use Throwable;

/**
 * Exceção relacionada a requisições HTTP
 */
class HttpException extends Exception
{
    private ?string $returnCode = null;
    private ?string $returnMessage = null;
    private ?string $messagePt = null;
    private string $context = ReturnMessageTranslator::CONTEXT_TRANSACTION;

    /** @var array<string, mixed>|null */
    private ?array $responseBody = null;

    /**
     * @param array<string, mixed>|null $responseBody
     */
    public function __construct(
        string $message = '',
        int $code = 0,
        ?Throwable $previous = null,
        ?string $returnCode = null,
        ?string $returnMessage = null,
        ?array $responseBody = null,
        ?string $messagePt = null,
        string $context = ReturnMessageTranslator::CONTEXT_TRANSACTION,
    ) {
        parent::__construct($message, $code, $previous);
        $this->returnCode = $returnCode;
        $this->returnMessage = $returnMessage;
        $this->responseBody = $responseBody;
        $this->context = $context;
        if ($messagePt !== null) {
            $this->messagePt = $messagePt;
        } else {
            [$brandMessage, $brandReturnCode] = ReturnMessageTranslator::extractBrandFromResponse($responseBody);
            $this->messagePt = ReturnMessageTranslator::translate(
                $returnCode,
                $returnMessage ?? ($message !== '' ? $message : null),
                $context,
                $brandMessage,
                $brandReturnCode
            );
        }
    }

    /**
     * @param mixed $responseData
     */
    public static function fromApiResponse(
        mixed $responseData,
        int $statusCode,
        string $prefix = '',
        string $context = ReturnMessageTranslator::CONTEXT_TRANSACTION,
    ): self {
        $body = is_array($responseData) ? $responseData : null;
        $errorMessage = 'Erro desconhecido';
        $errorCode = null;

        if ($body !== null) {
            if (is_string($body['message'] ?? null)) {
                $errorMessage = $body['message'];
            } elseif (is_string($body['returnMessage'] ?? null)) {
                $errorMessage = $body['returnMessage'];
            }

            if (isset($body['returnCode'])) {
                $errorCode = (string) $body['returnCode'];
            }
        }

        [$brandMessage, $brandReturnCode] = ReturnMessageTranslator::extractBrandFromResponse($body);
        $messagePt = ReturnMessageTranslator::translate(
            $errorCode,
            $errorMessage,
            $context,
            $brandMessage,
            $brandReturnCode
        );

        $message = $prefix;
        if ($errorCode !== null && $errorCode !== '') {
            $message .= $errorCode . ' - ';
        }
        $message .= $errorMessage;

        if ($body !== null) {
            $body['message_pt'] = $messagePt;
        }

        return new self(
            $message,
            $statusCode,
            null,
            $errorCode,
            $errorMessage,
            $body,
            $messagePt,
            $context
        );
    }

    public function getReturnCode(): ?string
    {
        return $this->returnCode;
    }

    public function getReturnMessage(): ?string
    {
        return $this->returnMessage;
    }

    public function getMessagePt(): ?string
    {
        return $this->messagePt;
    }

    public function getContext(): string
    {
        return $this->context;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getResponseBody(): ?array
    {
        return $this->responseBody;
    }
}
