<?php

declare(strict_types=1);

namespace RedeOAuth\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RedeOAuth\Environment;
use RedeOAuth\ERede;
use RedeOAuth\Http\HttpClientInterface;
use RedeOAuth\Store;
use RedeOAuth\Transaction;

class ERedeTest extends TestCase
{
    public function testCreateSendsBrandReturnOpenedHeader(): void
    {
        $client = $this->capturingClient();
        $erede = new ERede($this->store(), $client);

        $erede->create((new Transaction(10.00, 'pedido1'))
            ->creditCard('5448280000000007', '235', '12', '2028', 'John Snow'));

        $this->assertBrandReturnHeader($client->lastRequest);
        $this->assertSame('POST', $client->lastRequest?->getMethod());
    }

    public function testCaptureSendsBrandReturnOpenedHeader(): void
    {
        $client = $this->capturingClient();
        $erede = new ERede($this->store(), $client);

        $transaction = (new Transaction(10.00, 'pedido1'))->setTid('TID123');
        $erede->capture($transaction);

        $this->assertBrandReturnHeader($client->lastRequest);
        $this->assertSame('PUT', $client->lastRequest?->getMethod());
    }

    public function testCancelSendsBrandReturnOpenedHeader(): void
    {
        $client = $this->capturingClient();
        $erede = new ERede($this->store(), $client);

        $transaction = (new Transaction(10.00, 'pedido1'))->setTid('TID123');
        $erede->cancel($transaction);

        $this->assertBrandReturnHeader($client->lastRequest);
        $this->assertSame('POST', $client->lastRequest?->getMethod());
    }

    public function testGetSendsBrandReturnOpenedHeader(): void
    {
        $client = $this->capturingClient();
        $erede = new ERede($this->store(), $client);

        $erede->get('TID123');

        $this->assertBrandReturnHeader($client->lastRequest);
        $this->assertSame('GET', $client->lastRequest?->getMethod());
    }

    public function testGetByReferenceSendsBrandReturnOpenedHeader(): void
    {
        $client = $this->capturingClient();
        $erede = new ERede($this->store(), $client);

        $erede->getByReference('pedido1');

        $this->assertBrandReturnHeader($client->lastRequest);
    }

    public function testGetRefundsSendsBrandReturnOpenedHeader(): void
    {
        $client = $this->capturingClient();
        $erede = new ERede($this->store(), $client);

        $erede->getRefunds('TID123');

        $this->assertBrandReturnHeader($client->lastRequest);
    }

    private function store(): Store
    {
        return new Store('PV123', 'TOKEN123', Environment::sandbox());
    }

    /**
     * @return HttpClientInterface&object{lastRequest: ?RequestInterface}
     */
    private function capturingClient(): HttpClientInterface
    {
        return new class implements HttpClientInterface {
            public ?RequestInterface $lastRequest = null;

            public function send(RequestInterface $request): ResponseInterface
            {
                $this->lastRequest = $request;

                return new \GuzzleHttp\Psr7\Response(200, [], json_encode([
                    'returnCode' => '00',
                    'returnMessage' => 'Success.',
                    'tid' => 'TID123',
                ]));
            }
        };
    }

    private function assertBrandReturnHeader(?RequestInterface $request): void
    {
        $this->assertNotNull($request);
        $this->assertSame(
            ERede::TRANSACTION_RESPONSE_BRAND_OPENED,
            $request->getHeaderLine(ERede::TRANSACTION_RESPONSE_HEADER)
        );
    }
}

