<?php

declare(strict_types=1);

namespace RedeOAuth\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RedeOAuth\Http\HttpException;
use RedeOAuth\ReturnMessageTranslator;
use RedeOAuth\Tokenization\CryptogramResponse;
use RedeOAuth\Tokenization\TokenizationResponse;
use RedeOAuth\Tokenization\TokenManagementResponse;
use RedeOAuth\Tokenization\TokenQueryResponse;
use RedeOAuth\TransactionDetails;
use RedeOAuth\TransactionResponse;

class ReturnMessageTranslatorTest extends TestCase
{
    public function testTranslatesTransactionDeclineByEnglishMessage(): void
    {
        $this->assertSame(
            'Saldo insuficiente',
            ReturnMessageTranslator::translate('51', 'Insufficient funds')
        );
        $this->assertSame(
            'Não autorizado. Contate o emissor',
            ReturnMessageTranslator::translate('58', 'Unauthorized. Contact issuer.')
        );
        $this->assertSame(
            'Não autorizado. Saldo insuficiente',
            ReturnMessageTranslator::translate('111', 'Unauthorized. Insufficient funds.')
        );
    }

    public function testTranslatesTransactionByReturnCode(): void
    {
        $this->assertSame('Sucesso', ReturnMessageTranslator::translate('00', 'Success.'));
        $this->assertSame(
            'Transação não permitida para o emissor. Contate a Rede',
            ReturnMessageTranslator::translate('53')
        );
        $this->assertSame(
            'Pedido de transação com autenticação recebido. URL de redirecionamento enviada',
            ReturnMessageTranslator::translate('220')
        );
        $this->assertSame(
            'Estorno realizado com sucesso',
            ReturnMessageTranslator::translate('359')
        );
    }

    public function testPrefersEnglishMessageWhenCodeOverlapsTokenization(): void
    {
        $this->assertSame(
            'Produto ou serviço desabilitado para este estabelecimento. Contate a Rede',
            ReturnMessageTranslator::translate(
                '51',
                'Product or service disabled for this merchant. Contact Rede'
            )
        );
        $this->assertSame(
            'Motivo: valor inválido',
            ReturnMessageTranslator::translate(
                '51',
                'Reason: Invalid value',
                ReturnMessageTranslator::CONTEXT_TOKENIZATION
            )
        );
    }

    public function testTranslatesTokenizationAndCryptogramCodes(): void
    {
        $this->assertSame(
            'Cartão expirado',
            ReturnMessageTranslator::translate('22', 'Expired card', ReturnMessageTranslator::CONTEXT_TOKENIZATION)
        );
        $this->assertSame(
            'Serviço não habilitado para este estabelecimento',
            ReturnMessageTranslator::translate('23', null, ReturnMessageTranslator::CONTEXT_TOKENIZATION)
        );
        $this->assertSame(
            'Criptograma indisponível. Verifique o status do token',
            ReturnMessageTranslator::translate(
                '38',
                'TokenCryptogram unavailable. Check the token status',
                ReturnMessageTranslator::CONTEXT_TOKENIZATION
            )
        );
        $this->assertSame(
            'Serviço temporariamente indisponível',
            ReturnMessageTranslator::translate('29', null, ReturnMessageTranslator::CONTEXT_TOKENIZATION)
        );
        $this->assertSame(
            'Falha',
            ReturnMessageTranslator::translate('33', 'Failed', ReturnMessageTranslator::CONTEXT_TOKENIZATION)
        );
    }

    public function testTranslatesBrandMessages(): void
    {
        $this->assertSame(
            'Cartão não elegível para tokenização no momento',
            ReturnMessageTranslator::translateBrandMessage(
                'cardNotEligible: This card cannot be used for tokenization at this moment'
            )
        );
        $this->assertSame(
            'Cartão não permitido',
            ReturnMessageTranslator::translateBrandMessage('Card not allowed')
        );
        $this->assertSame(
            'O emissor recusou a tentativa de tokenização',
            ReturnMessageTranslator::translateBrandMessage(
                'ISSUER_DECLINED: The issuer declined the tokenization attempt.'
            )
        );
        $this->assertSame(
            'PAN inválido',
            ReturnMessageTranslator::translateBrandMessage('INVALID_PAN: something unexpected')
        );
        $this->assertNull(ReturnMessageTranslator::translateBrandMessage(null));
    }

    public function testBrandMessageOverridesERedeMessagePt(): void
    {
        $this->assertSame(
            'Não autorizada',
            ReturnMessageTranslator::translate(
                '124',
                'Unauthorized. Contact Rede',
                ReturnMessageTranslator::CONTEXT_TRANSACTION,
                'Refused',
                '51'
            )
        );
        $this->assertSame(
            'Não autorizado. Contate a Rede',
            ReturnMessageTranslator::translate('124', 'Unauthorized. Contact Rede')
        );
        $this->assertSame(
            'Não autorizada',
            ReturnMessageTranslator::translate(
                '124',
                'Unauthorized. Contact Rede',
                ReturnMessageTranslator::CONTEXT_TRANSACTION,
                null,
                '51'
            )
        );
    }

    public function testBrandAbecsMessages(): void
    {
        $this->assertSame(
            'Contate a central do seu cartão',
            ReturnMessageTranslator::translateBrandMessage('Please contact issuer')
        );
        $this->assertSame(
            'Transação não permitida para o cartão - não tente novamente',
            ReturnMessageTranslator::translateBrandMessage(
                'Transaction not permitted to cardholder. Do not retry.'
            )
        );
        $this->assertSame(
            'Recusado pela Rede: Emissor nunca aprovará',
            ReturnMessageTranslator::translateBrand(null, 'N01')
        );
        $this->assertSame(
            'Não autorizada',
            ReturnMessageTranslator::translateBrand(null, '51')
        );
        $this->assertSame(
            'Por favor, contate o emissor',
            ReturnMessageTranslator::translate('85', 'Please contact issuer')
        );
    }

    public function testTransactionResponsePrefersBrandReturnMessage(): void
    {
        $response = new TransactionResponse([
            'returnCode' => '124',
            'returnMessage' => 'Unauthorized. Contact Rede',
            'brand' => [
                'name' => 'Visa',
                'returnCode' => '51',
                'returnMessage' => 'Refused',
            ],
        ]);

        $this->assertSame('124', $response->getReturnCode());
        $this->assertSame('Unauthorized. Contact Rede', $response->getReturnMessage());
        $this->assertSame('51', $response->getBrandReturnCode());
        $this->assertSame('Refused', $response->getBrandReturnMessage());
        $this->assertSame('Não autorizada', $response->getMessagePt());

        $safe = $response->toSafeArray();
        $this->assertSame('Não autorizada', $safe['message_pt']);
        $this->assertSame('51', $safe['brand']['returnCode']);
        $this->assertSame('Refused', $safe['brand']['returnMessage']);
        $this->assertSame('Não autorizada', $safe['brand']['message_pt']);
    }

    public function testTransactionResponseReadsBrandFromAuthorization(): void
    {
        $response = new TransactionResponse([
            'authorization' => [
                'tid' => 'TID1',
                'returnCode' => '00',
                'returnMessage' => 'Success.',
                'brand' => [
                    'name' => 'Mastercard',
                    'returnCode' => '00',
                    'returnMessage' => 'Success.',
                ],
            ],
        ]);

        $this->assertSame('Mastercard', $response->getBrandName());
        $this->assertSame('00', $response->getBrandReturnCode());
        $this->assertSame('Sucesso', $response->getMessagePt());
    }

    public function testHttpExceptionPrefersBrandMessage(): void
    {
        $exception = HttpException::fromApiResponse(
            [
                'returnCode' => '124',
                'returnMessage' => 'Unauthorized. Contact Rede',
                'brand' => [
                    'name' => 'Visa',
                    'returnCode' => '54',
                    'returnMessage' => 'Format error. Verify card data',
                ],
            ],
            400
        );

        $this->assertSame('124', $exception->getReturnCode());
        $this->assertSame('Unauthorized. Contact Rede', $exception->getReturnMessage());
        $this->assertSame('Verifique os dados do cartão', $exception->getMessagePt());
        $this->assertSame('Verifique os dados do cartão', $exception->getResponseBody()['message_pt'] ?? null);
    }

    public function testHttpExceptionFromApiResponseIncludesMessagePt(): void
    {
        $exception = HttpException::fromApiResponse(
            ['returnCode' => '111', 'returnMessage' => 'Unauthorized. Insufficient funds.'],
            400
        );

        $this->assertSame('111', $exception->getReturnCode());
        $this->assertSame('Unauthorized. Insufficient funds.', $exception->getReturnMessage());
        $this->assertSame('Não autorizado. Saldo insuficiente', $exception->getMessagePt());
        $this->assertSame('Não autorizado. Saldo insuficiente', $exception->getResponseBody()['message_pt'] ?? null);
    }

    public function testTransactionResponseToSafeArrayIncludesMessagePt(): void
    {
        $response = new TransactionResponse([
            'returnCode' => '79',
            'returnMessage' => 'Expired card. Transaction cannot be resubmitted. Contact issuer.',
            'cardBin' => '411111',
            'last4' => '1111',
        ]);

        $safe = $response->toSafeArray();

        $this->assertSame(
            'Cartão expirado. A transação não pode ser reenviada. Contate o emissor',
            $safe['message_pt']
        );
        $this->assertSame('Visa', $safe['brand']['name']);
        $this->assertArrayHasKey('message_pt', $safe['brand']);
    }

    public function testTransactionDetailsFromExceptionIncludesMessagePt(): void
    {
        $exception = HttpException::fromApiResponse(
            [
                'returnCode' => '51',
                'returnMessage' => 'Insufficient funds',
                'brand' => ['name' => 'Visa', 'message' => 'Not enough balance'],
            ],
            400
        );

        $details = TransactionDetails::fromException($exception, ['reference' => 'pedido123']);
        $data = $details->toArray();

        $this->assertSame('Saldo insuficiente', $data['message_pt']);
        $this->assertSame('Saldo insuficiente', $data['brand']['message_pt']);
        $this->assertSame('51', $data['returnCode']);
    }

    public function testTokenizationResponsesIncludeMessagePt(): void
    {
        $created = new TokenizationResponse([
            'returnCode' => '22',
            'returnMessage' => 'Expired card',
        ]);
        $this->assertSame('Cartão expirado', $created->getMessagePt());
        $this->assertSame('Cartão expirado', $created->toSafeArray()['message_pt']);

        $query = new TokenQueryResponse([
            'returnCode' => '33',
            'returnMessage' => 'Failed',
            'brand' => [
                'name' => 'Visa',
                'message' => 'cardNotEligible: This card cannot be used for tokenization at this moment',
            ],
        ]);
        $safeQuery = $query->toSafeArray();
        $this->assertSame(
            'Cartão não elegível para tokenização no momento',
            $safeQuery['message_pt']
        );
        $this->assertSame(
            'Cartão não elegível para tokenização no momento',
            $safeQuery['brand']['message_pt']
        );

        $cryptogram = new CryptogramResponse([
            'returnCode' => '38',
            'returnMessage' => 'TokenCryptogram unavailable. Check the token status',
        ]);
        $this->assertSame(
            'Criptograma indisponível. Verifique o status do token',
            $cryptogram->getMessagePt()
        );

        $management = new TokenManagementResponse([
            'returnCode' => '23',
            'returnMessage' => 'Service not enabled for this establishment',
        ]);
        $this->assertSame(
            'Serviço não habilitado para este estabelecimento',
            $management->toSafeArray()['message_pt']
        );
    }

    public function testUnknownCodeFallsBackToOriginalMessage(): void
    {
        $this->assertSame(
            'Some brand new error',
            ReturnMessageTranslator::translate('9999', 'Some brand new error')
        );
        $this->assertSame(
            'Erro desconhecido',
            ReturnMessageTranslator::translate('9999')
        );
        $this->assertNull(ReturnMessageTranslator::translate(null, null));
    }
}
