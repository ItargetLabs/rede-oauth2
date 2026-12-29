<?php

declare(strict_types=1);

namespace RedeOAuth\StoredCard;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Request;
use Psr\Http\Message\ResponseInterface;
use RedeOAuth\ERede;
use RedeOAuth\Http\AuthenticatedHttpClient;
use RedeOAuth\Http\HttpClientInterface;
use RedeOAuth\Http\HttpException;
use RedeOAuth\OAuth\ManagesAccessToken;
use RedeOAuth\OAuth\OAuthClient;
use RedeOAuth\OAuth\Token;
use RedeOAuth\Store;
use RedeOAuth\Tokenization\CardBrandTokenizationClient;
use RedeOAuth\Tokenization\TokenizationRequest;
use SensitiveParameter;

/**
 * Cofre de Cartões da Rede: guarda o cartão, cobra com o token (cardToken), consulta e remove. Não precisa de
 * criptograma nem de webhook.
 */
class StoredCardClient
{
    use ManagesAccessToken;

    private const TIMEOUT_SECONDS = 30;

    private const CONNECT_TIMEOUT_SECONDS = 10;

    /** Referência já usada: a cobrança anterior com ela pode ter sido aprovada. */
    private const REPEATED_CHARGE_CODES = ['42', '122'];

    private const CHARGE_NOT_FOUND = '78';

    private const TOKEN_NOT_FOUND = '81';

    private const TOKEN_ACTION_NOT_ALLOWED = '52';

    private const REMOVED_TOKEN_STATUS = ['delete', 'deleted'];

    private readonly HttpClientInterface $httpClient;

    private readonly CardBrandTokenizationClient $tokenizationClient;

    public function __construct(
        private readonly Store $store,
        ?HttpClientInterface $httpClient = null,
        ?Token $accessToken = null
    ) {
        $this->httpClient = $httpClient ?? new AuthenticatedHttpClient(
            $store,
            $store->getOAuthClient()
                ?? new OAuthClient($store->getEnvironment()->getTokenServiceBaseUrl() . '/oauth2/token'),
            new Client(['timeout' => self::TIMEOUT_SECONDS, 'connect_timeout' => self::CONNECT_TIMEOUT_SECONDS]),
            $accessToken
        );
        $this->tokenizationClient = new CardBrandTokenizationClient($store, $this->httpClient);
    }

    /**
     * @return string token do cartão (tokenizationId), usado como cardToken na cobrança
     * @throws HttpException
     */
    public function storeCard(TokenizationRequest $request): string
    {
        $response = $this->tokenizationClient->createTokenization($request);
        $token = (string) $response->getTokenizationId();
        if (!$response->isSuccess() || $token === '') {
            throw new HttpException(
                message: 'A Rede não devolveu o token do cartão',
                returnCode: $response->getReturnCode(),
                returnMessage: $response->getReturnMessage()
            );
        }

        return $token;
    }

    /**
     * Cobrança recusada volta com status REJECTED. HttpException significa que a Rede não cobrou.
     *
     * @throws UnknownChargeResultException não dá para saber se cobrou
     * @throws HttpException
     */
    public function chargeStoredCard(StoredCardChargeRequest $request): StoredCardCharge
    {
        $this->ensureAuthenticated();
        try {
            $response = $this->httpClient->send(new Request(
                'POST',
                $this->transactionsUrl(),
                $this->headers(),
                json_encode($request->toArray(), JSON_THROW_ON_ERROR)
            ));
        } catch (HttpException $e) {
            throw $this->unknown('A Rede não respondeu à cobrança', $e);
        }
        $data = $this->decode($response);
        $returnCode = (string) ($data['returnCode'] ?? '');

        if ($returnCode === '' || $this->isServerError($response) || $this->isRepeated($returnCode)) {
            throw $this->unknown('A Rede não confirmou a cobrança', null, $response, $data);
        }
        if (!empty($data['tid'])) {
            return StoredCardCharge::fromCreation($data);
        }
        if ($response->getStatusCode() < 400) {
            throw $this->unknown('A Rede respondeu sem o número da transação', null, $response, $data);
        }

        throw HttpException::fromApiResponse($data, $response->getStatusCode());
    }

    /**
     * @return StoredCardCharge|null null só quando a Rede afirma que a cobrança não existe
     * @throws UnknownChargeResultException
     */
    public function findChargeByReference(string $reference): ?StoredCardCharge
    {
        try {
            $response = $this->httpClient->send(new Request(
                'GET',
                $this->transactionsUrl() . '?' . http_build_query(['reference' => $reference]),
                $this->headers()
            ));
        } catch (HttpException $e) {
            throw $this->unknown('A Rede não respondeu à consulta', $e);
        }
        $data = $this->decode($response);
        if ($response->getStatusCode() === 404 && (string) ($data['returnCode'] ?? '') === self::CHARGE_NOT_FOUND) {
            return null;
        }
        $authorization = $data['authorization'] ?? null;
        $isAnswer = $response->getStatusCode() === 200
            && is_array($authorization)
            && !empty($authorization['tid'])
            && (string) ($authorization['reference'] ?? '') === $reference;
        if (!$isAnswer) {
            throw $this->unknown('A Rede não respondeu à consulta', null, $response, $data);
        }

        return StoredCardCharge::fromQuery($authorization);
    }

    /**
     * A Rede só deixa apagar depois que a bandeira ativa o token, minutos após guardar o cartão. Antes disso lança
     * HttpException com o código 52: tente de novo mais tarde.
     *
     * @return bool false quando o cartão já não estava lá
     * @throws HttpException
     */
    public function removeStoredCard(#[SensitiveParameter] string $cardToken): bool
    {
        try {
            $this->tokenizationClient->manageToken(
                $cardToken,
                CardBrandTokenizationClient::STATUS_DELETED,
                CardBrandTokenizationClient::REASON_CUSTOMER_REQUEST
            );

            return true;
        } catch (HttpException $e) {
            if ($e->getReturnCode() === self::TOKEN_NOT_FOUND || $this->wasRemoved($cardToken, $e)) {
                return false;
            }
            throw $e;
        }
    }

    /**
     * @throws HttpException
     */
    private function wasRemoved(#[SensitiveParameter] string $cardToken, HttpException $failure): bool
    {
        if ($failure->getReturnCode() !== self::TOKEN_ACTION_NOT_ALLOWED) {
            return false;
        }
        $status = strtolower((string) $this->tokenizationClient->getToken($cardToken)->getTokenizationStatus());

        return in_array($status, self::REMOVED_TOKEN_STATUS, true);
    }

    /**
     * Falha no login acontece antes da cobrança, então não pode virar resultado desconhecido.
     *
     * @throws HttpException
     */
    private function ensureAuthenticated(): void
    {
        if ($this->httpClient instanceof AuthenticatedHttpClient) {
            $this->httpClient->getAccessToken();
        }
    }

    private function transactionsUrl(): string
    {
        return $this->store->getEnvironment()->getApiUrl() . '/v2/transactions';
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [ERede::TRANSACTION_RESPONSE_HEADER => ERede::TRANSACTION_RESPONSE_BRAND_OPENED];
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(ResponseInterface $response): array
    {
        $data = json_decode((string) $response->getBody(), true);

        return is_array($data) ? $data : [];
    }

    private function isServerError(ResponseInterface $response): bool
    {
        return $response->getStatusCode() >= 500;
    }

    private function isRepeated(string $returnCode): bool
    {
        return in_array($returnCode, self::REPEATED_CHARGE_CODES, true);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function unknown(
        string $message,
        ?HttpException $previous = null,
        ?ResponseInterface $response = null,
        array $data = []
    ): UnknownChargeResultException {
        return new UnknownChargeResultException(
            message: $message,
            code: $response?->getStatusCode() ?? 0,
            previous: $previous,
            returnCode: isset($data['returnCode']) ? (string) $data['returnCode'] : null,
            returnMessage: is_string($data['returnMessage'] ?? null) ? $data['returnMessage'] : null
        );
    }
}
