<?php

declare(strict_types=1);

namespace RedeOAuth\StoredCard;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Request;
use InvalidArgumentException;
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

    /**
     * Códigos que não provam que a Rede deixou de cobrar: referência já usada (42 e 122) e falha ou tempo esgotado no
     * processamento (os demais). A consulta pela referência é que diz o resultado.
     */
    private const INCONCLUSIVE_CODES = ['42', '64', '74', '106', '121', '122', '150', '899'];

    /** Credencial já armazenada: com zero a Rede não trata o cartão como guardado. */
    private const STORED_CREDENTIAL = 2;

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
            $store->getOAuthClient() ?? new OAuthClient(
                $store->getEnvironment()->getTokenServiceBaseUrl() . '/oauth2/token',
                $this->guzzle()
            ),
            $this->guzzle(),
            $accessToken
        );
        $this->tokenizationClient = new CardBrandTokenizationClient($store, $this->httpClient);
    }

    /**
     * @return string token do cartão (tokenizationId), usado como cardToken na cobrança
     * @throws HttpException
     * @throws InvalidArgumentException
     */
    public function storeCard(#[SensitiveParameter] TokenizationRequest $request): string
    {
        if ($request->getStorageCard() !== self::STORED_CREDENTIAL) {
            throw new InvalidArgumentException('Para guardar o cartão, storageCard deve ser 2');
        }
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
    public function chargeStoredCard(#[SensitiveParameter] StoredCardChargeRequest $request): StoredCardCharge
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
            throw new UnknownChargeResultException($request->reference, $e->getMessage());
        }
        $data = $this->decode($response);
        $returnCode = (string) ($data['returnCode'] ?? '');

        if ($this->isInconclusive($response, $returnCode)) {
            throw $this->unknown($request->reference, 'a Rede não confirmou a cobrança', $data);
        }
        if (!empty($data['tid'])) {
            return StoredCardCharge::fromCreation($data);
        }
        if ($response->getStatusCode() < 400) {
            throw $this->unknown($request->reference, 'a Rede respondeu sem o número da transação', $data);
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
            throw new UnknownChargeResultException($reference, $e->getMessage());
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
            throw $this->unknown($reference, 'a Rede não respondeu à consulta', $data);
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
            $response = $this->tokenizationClient->manageToken(
                $cardToken,
                CardBrandTokenizationClient::STATUS_DELETED,
                CardBrandTokenizationClient::REASON_CUSTOMER_REQUEST
            );
            if (!$response->isSuccess()) {
                throw new HttpException(
                    message: 'A Rede não confirmou a remoção do cartão',
                    returnCode: $response->getReturnCode(),
                    returnMessage: $response->getReturnMessage()
                );
            }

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

    private function isInconclusive(ResponseInterface $response, string $returnCode): bool
    {
        return $returnCode === ''
            || $response->getStatusCode() >= 500
            || in_array($returnCode, self::INCONCLUSIVE_CODES, true);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function unknown(string $reference, string $reason, array $data): UnknownChargeResultException
    {
        return new UnknownChargeResultException(
            $reference,
            $reason,
            isset($data['returnCode']) ? (string) $data['returnCode'] : null
        );
    }

    private function guzzle(): Client
    {
        return new Client(['timeout' => self::TIMEOUT_SECONDS, 'connect_timeout' => self::CONNECT_TIMEOUT_SECONDS]);
    }
}
