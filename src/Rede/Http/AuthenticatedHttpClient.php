<?php

declare(strict_types=1);

namespace RedeOAuth\Http;

use GuzzleHttp\Client;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RedeOAuth\OAuth\OAuthClientInterface;
use RedeOAuth\OAuth\Token;
use RedeOAuth\Store;

/**
 * Cliente HTTP autenticado com OAuth
 */
class AuthenticatedHttpClient implements HttpClientInterface
{
    private ClientInterface $httpClient;
    private OAuthClientInterface $oauthClient;
    private Store $store;
    private ?Token $token = null;

    public function __construct(
        Store $store,
        OAuthClientInterface $oauthClient,
        ?ClientInterface $httpClient = null,
        ?Token $accessToken = null
    ) {
        $this->store = $store;
        $this->oauthClient = $oauthClient;
        $this->httpClient = $httpClient ?? new Client();
        $this->token = $accessToken;
    }

    /**
     * Define um access token previamente obtido.
     */
    public function setAccessToken(?Token $token): void
    {
        $this->token = $token;
    }

    /**
     * Retorna o access token atual, gerando um novo se necessário.
     *
     * @throws HttpException
     */
    public function getAccessToken(): Token
    {
        $this->ensureValidToken();

        /** @var Token $token */
        $token = $this->token;

        return $token;
    }

    /**
     * Envia uma requisição HTTP autenticada. A exceção do Guzzle não é encadeada: ela leva a requisição inteira, com
     * o número do cartão, o código de segurança e o token de acesso.
     *
     * @param RequestInterface $request
     * @return ResponseInterface
     * @throws HttpException
     */
    public function send(RequestInterface $request): ResponseInterface
    {
        // Garante que temos um token válido
        $token = $this->getAccessToken();
        $request = $request->withHeader('Authorization', $token->toAuthorizationHeader());
        $request = $request->withHeader('Content-Type', 'application/json');
        $request = $request->withHeader('Accept', 'application/json');

        try {
            $response = $this->httpClient->sendRequest($request);

            // Se receber 401, tenta renovar o token e reenvia
            if ($response->getStatusCode() === 401) {
                $this->token = null;
                $token = $this->getAccessToken();
                $request = $request->withHeader('Authorization', $token->toAuthorizationHeader());
                $response = $this->httpClient->sendRequest($request);
            }

            return $response;
        } catch (ClientExceptionInterface $e) {
            throw new HttpException('Erro ao enviar requisição HTTP: ' . $e->getMessage());
        }
    }

    /**
     * Garante que temos um token válido
     *
     * @return void
     * @throws HttpException
     */
    private function ensureValidToken(): void
    {
        if ($this->token === null || $this->token->isExpired()) {
            try {
                $this->token = $this->oauthClient->getAccessToken(
                    $this->store->getFiliation(),
                    $this->store->getToken()
                );
            } catch (\RedeOAuth\OAuth\OAuthException $e) {
                throw new HttpException('Erro ao obter token OAuth: ' . $e->getMessage(), $e->getCode(), $e);
            }
        }
    }
}
