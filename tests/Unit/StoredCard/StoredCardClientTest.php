<?php

declare(strict_types=1);

namespace RedeOAuth\Tests\Unit\StoredCard;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use RedeOAuth\Environment;
use RedeOAuth\Http\AuthenticatedHttpClient;
use RedeOAuth\Http\HttpException;
use RedeOAuth\OAuth\OAuthClientInterface;
use RedeOAuth\OAuth\OAuthException;
use RedeOAuth\OAuth\Token;
use RedeOAuth\Store;
use RedeOAuth\StoredCard\StoredCardChargeRequest;
use RedeOAuth\StoredCard\StoredCardChargeStatus;
use RedeOAuth\StoredCard\StoredCardClient;
use RedeOAuth\StoredCard\UnknownChargeResultException;
use RedeOAuth\Tokenization\TokenizationRequest;

class StoredCardClientTest extends TestCase
{
    private const REFERENCE = '2912202610000012345';

    /** @var list<RequestInterface> */
    private array $sent = [];

    public function testStoresTheCardAndReturnsItsToken(): void
    {
        $client = $this->client($this->json(201, ['returnCode' => '00', 'tokenizationId' => 'token-1']));

        $this->assertSame('token-1', $client->storeCard($this->tokenization()));
        $this->assertTrue($this->sentBody(0)['embeddedZeroDollar']);
    }

    public function testStoreWithoutTokenFails(): void
    {
        $this->expectException(HttpException::class);

        $this->client($this->json(200, ['returnCode' => '00']))->storeCard($this->tokenization());
    }

    public function testChargesWithTheTokenAndTheWholeReference(): void
    {
        $charge = $this->client($this->approved())->chargeStoredCard($this->charge());

        $this->assertSame([
            'capture' => true,
            'kind' => 'credit',
            'reference' => self::REFERENCE,
            'amount' => 15075,
            'cardToken' => 'token-1',
            'storageCard' => '2',
            'transactionCredentials' => ['credentialId' => '01'],
            'installments' => 3,
        ], $this->sentBody(0));
        $this->assertSame(StoredCardChargeStatus::APPROVED, $charge->status);
        $this->assertSame('100', $charge->tid);
        $this->assertSame('123456', $charge->authorizationCode);
        $this->assertSame(15075, $charge->amount);
    }

    public function testRefusedChargeIsReturnedAsRejected(): void
    {
        $charge = $this->client(
            $this->json(400, ['tid' => '101', 'returnCode' => '58', 'returnMessage' => 'Unauthorized.'])
        )->chargeStoredCard($this->charge());

        $this->assertSame(StoredCardChargeStatus::REJECTED, $charge->status);
        $this->assertSame('58', $charge->returnCode);
    }

    public function testInvalidRequestWasNotCharged(): void
    {
        try {
            $this->client($this->json(408, ['returnCode' => '2001', 'returnMessage' => 'cardToken not registered.']))
                ->chargeStoredCard($this->charge());
            $this->fail('Era esperada HttpException');
        } catch (HttpException $e) {
            $this->assertSame('2001', $e->getReturnCode());
        }
    }

    /**
     * @return array<string, array{Response|ConnectException}>
     */
    public static function unknownAnswerProvider(): array
    {
        return [
            'sem resposta' => [new ConnectException('timeout', new Request('POST', '/'))],
            'erro da Rede' => [new Response(500, [], '{"returnCode":"899","returnMessage":"Unsuccessful."}')],
            'corpo que não é JSON' => [new Response(502, [], '<html>')],
            'sucesso sem transação' => [new Response(200, [], '{"returnCode":"00"}')],
            'tempo esgotado na Rede' => [new Response(400, [], '{"returnCode":"150","tid":"1"}')],
            'falha na comunicação' => [new Response(400, [], '{"returnCode":"74","tid":"1"}')],
            'tempo esgotado sem transação' => [new Response(400, [], '{"returnCode":"150"}')],
            'referência repetida' => [new Response(422, [], '{"returnCode":"42","returnMessage":"Reference"}')],
        ];
    }

    /**
     * @dataProvider unknownAnswerProvider
     */
    public function testUnconfirmedChargeIsUnknown(Response|ConnectException $answer): void
    {
        try {
            $this->client($answer)->chargeStoredCard($this->charge());
            $this->fail('Era esperada UnknownChargeResultException');
        } catch (UnknownChargeResultException $e) {
            $this->assertSame(self::REFERENCE, $e->reference);
        }
    }

    public function testTimeoutWhileStoringDoesNotCarryTheCardNorTheAccessToken(): void
    {
        $timeout = new ConnectException('timeout', new Request('POST', '/', [], '5448280000000007'));

        try {
            $this->client($timeout)->storeCard($this->tokenization());
            $this->fail('Era esperada HttpException');
        } catch (HttpException $e) {
            $this->assertNull($e->getPrevious());
        }
    }

    public function testCardThatIsNotToBeStoredIsNotSent(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->client()->storeCard(new TokenizationRequest('5448280000000007', '12', '2028', 'c@example.com'));
    }

    public function testRemovalNotConfirmedByTheCodeFails(): void
    {
        $this->expectException(HttpException::class);

        $this->client($this->json(200, ['returnCode' => '52']))->removeStoredCard('token-1');
    }

    public function testLoginFailureHappensBeforeTheCharge(): void
    {
        $oauth = $this->createMock(OAuthClientInterface::class);
        $oauth->method('getAccessToken')->willThrowException(new OAuthException('invalid_client'));
        $store = new Store('1', 'x', Environment::sandbox(), $oauth);

        $this->expectException(HttpException::class);

        (new StoredCardClient($store))->chargeStoredCard($this->charge());
    }

    /**
     * @return array<string, array{string, StoredCardChargeStatus}>
     */
    public static function statusProvider(): array
    {
        return [
            'aprovada' => ['Approved', StoredCardChargeStatus::APPROVED],
            'negada' => ['Denied', StoredCardChargeStatus::REJECTED],
            'cancelada' => ['Canceled', StoredCardChargeStatus::CANCELLED],
            'pendente' => ['Pending', StoredCardChargeStatus::PENDING],
            'desconhecida' => ['Outro', StoredCardChargeStatus::PENDING],
        ];
    }

    /**
     * @dataProvider statusProvider
     */
    public function testFindsTheChargeByReference(string $status, StoredCardChargeStatus $expected): void
    {
        $charge = $this->client($this->query($status, self::REFERENCE))->findChargeByReference(self::REFERENCE);

        $this->assertSame($expected, $charge?->status);
        $this->assertSame('reference=' . self::REFERENCE, $this->sent[0]->getUri()->getQuery());
    }

    public function testChargeThatDoesNotExistIsNull(): void
    {
        $client = $this->client($this->json(404, ['returnCode' => '78']));

        $this->assertNull($client->findChargeByReference(self::REFERENCE));
    }

    /**
     * @return array<string, array{Response|ConnectException}>
     */
    public static function inconclusiveQueryProvider(): array
    {
        return [
            'sem resposta' => [new ConnectException('timeout', new Request('GET', '/'))],
            '404 sem o código da Rede' => [new Response(404, [], '{}')],
            'erro da Rede' => [new Response(500)],
            'cobrança de outra referência' => [
                new Response(200, [], '{"authorization":{"tid":"1","status":"Approved","reference":"9"}}'),
            ],
        ];
    }

    /**
     * @dataProvider inconclusiveQueryProvider
     */
    public function testInconclusiveQueryIsNeverNull(Response|ConnectException $answer): void
    {
        $this->expectException(UnknownChargeResultException::class);

        $this->client($answer)->findChargeByReference(self::REFERENCE);
    }

    public function testRemovesTheCard(): void
    {
        $this->assertTrue($this->client($this->json(200, ['returnCode' => '00']))->removeStoredCard('token-1'));
        $this->assertSame('delete', $this->sentBody(0)['tokenizationStatus']);
    }

    public function testCardNotFoundIsAlreadyRemoved(): void
    {
        $this->assertFalse($this->client($this->json(404, ['returnCode' => '81']))->removeStoredCard('token-1'));
    }

    public function testRemovingAgainIsAlreadyRemoved(): void
    {
        $client = $this->client(
            $this->json(400, ['returnCode' => '52']),
            $this->json(200, ['returnCode' => '00', 'tokenizationStatus' => 'Deleted'])
        );

        $this->assertFalse($client->removeStoredCard('token-1'));
    }

    public function testCardNotYetActivatedByTheBrandHasToBeRemovedLater(): void
    {
        $client = $this->client(
            $this->json(400, ['returnCode' => '52']),
            $this->json(200, ['returnCode' => '00', 'tokenizationStatus' => 'Active'])
        );

        $this->expectException(HttpException::class);

        $client->removeStoredCard('token-1');
    }

    /**
     * @return array<string, array{string, string, int, int}>
     */
    public static function invalidChargeProvider(): array
    {
        return [
            'sem token' => ['', 'r1', 100, 1],
            'sem referência' => ['t', '', 100, 1],
            'referência com símbolo' => ['t', 'r-1', 100, 1],
            'referência longa' => ['t', str_repeat('1', 51), 100, 1],
            'sem valor' => ['t', 'r1', 0, 1],
            'sem parcela' => ['t', 'r1', 100, 0],
            'parcelas demais' => ['t', 'r1', 100, 13],
        ];
    }

    /**
     * @dataProvider invalidChargeProvider
     */
    public function testInvalidChargeIsNotSent(string $token, string $reference, int $amount, int $installments): void
    {
        $this->expectException(InvalidArgumentException::class);

        new StoredCardChargeRequest($token, $reference, $amount, $installments);
    }

    public function testSingleInstallmentIsNotSent(): void
    {
        $this->assertArrayNotHasKey('installments', (new StoredCardChargeRequest('t', 'r1', 100))->toArray());
    }

    private function client(Response|ConnectException ...$answers): StoredCardClient
    {
        $stack = HandlerStack::create(new MockHandler(array_values($answers)));
        $stack->push(Middleware::tap(function (RequestInterface $request): void {
            $this->sent[] = $request;
        }));
        $oauth = $this->createMock(OAuthClientInterface::class);
        $oauth->method('getAccessToken')->willReturn(new Token('acesso', 'Bearer', 3600));
        $store = new Store('1', 'x', Environment::sandbox(), $oauth);

        return new StoredCardClient(
            $store,
            new AuthenticatedHttpClient($store, $oauth, new Client(['handler' => $stack]))
        );
    }

    private function charge(): StoredCardChargeRequest
    {
        return new StoredCardChargeRequest('token-1', self::REFERENCE, 15075, 3);
    }

    private function tokenization(): TokenizationRequest
    {
        return new TokenizationRequest('5448280000000007', '12', '2028', 'comprador@example.com', 2);
    }

    private function approved(): Response
    {
        return $this->json(200, [
            'tid' => '100',
            'reference' => self::REFERENCE,
            'nsu' => '55',
            'amount' => 15075,
            'returnCode' => '00',
            'returnMessage' => 'Success.',
            'brand' => ['authorizationCode' => '123456'],
        ]);
    }

    private function query(string $status, string $reference): Response
    {
        return $this->json(200, ['authorization' => ['tid' => '100', 'status' => $status, 'reference' => $reference]]);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function json(int $status, array $body): Response
    {
        return new Response($status, [], (string) json_encode($body));
    }

    /**
     * @return array<string, mixed>
     */
    private function sentBody(int $index): array
    {
        return json_decode((string) $this->sent[$index]->getBody(), true);
    }
}
