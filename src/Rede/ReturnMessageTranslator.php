<?php

declare(strict_types=1);

namespace RedeOAuth;

// phpcs:disable Generic.Files.LineLength -- catálogo de mensagens oficiais da e-Rede

/**
 * Traduz returnCode / returnMessage da e-Rede para português (message_pt).
 *
 * Fontes:
 * - Portal do Desenvolvedor e.Rede (transações, tokenização, criptograma, Pix)
 *   https://developer.userede.com.br/e-rede
 * - Manual de integração e.Rede (códigos de retorno e mensagens em inglês)
 */
class ReturnMessageTranslator
{
    public const CONTEXT_TRANSACTION = 'transaction';
    public const CONTEXT_TOKENIZATION = 'tokenization';

    /**
     * Traduz a mensagem da API. Prefere a mensagem da bandeira (ABECS) quando
     * presente; senão o texto em inglês da e-Rede e, na ausência, o código.
     */
    public static function translate(
        ?string $returnCode,
        ?string $returnMessage = null,
        string $context = self::CONTEXT_TRANSACTION,
        ?string $brandMessage = null,
        ?string $brandReturnCode = null,
    ): ?string {
        $fromBrand = self::translateBrand($brandMessage, $brandReturnCode);
        if ($fromBrand !== null) {
            return $fromBrand;
        }

        if (self::isBlank($returnCode) && self::isBlank($returnMessage)) {
            return null;
        }

        $fromMessage = self::translateEnglishMessage($returnMessage);
        if ($fromMessage !== null) {
            return $fromMessage;
        }

        $catalog = $context === self::CONTEXT_TOKENIZATION
            ? self::TOKENIZATION_BY_CODE
            : self::TRANSACTION_BY_CODE;

        $fromCode = self::lookupByCode($catalog, $returnCode);
        if ($fromCode !== null) {
            return $fromCode;
        }

        if (!self::isBlank($returnMessage)) {
            return trim((string) $returnMessage);
        }

        return 'Erro desconhecido';
    }

    /**
     * Traduz o retorno da bandeira (mensagem ABECS ou código ISO 8583).
     */
    public static function translateBrand(?string $message, ?string $returnCode = null): ?string
    {
        $fromMessage = self::translateBrandMessage($message);
        if ($fromMessage !== null) {
            return $fromMessage;
        }

        return self::lookupBrandByCode($returnCode);
    }

    public static function translateBrandMessage(?string $message): ?string
    {
        if (self::isBlank($message)) {
            return null;
        }

        $normalized = self::normalizeMessage((string) $message);
        if (isset(self::BRAND_BY_MESSAGE[$normalized])) {
            return self::BRAND_BY_MESSAGE[$normalized];
        }

        $prefix = self::brandPrefix($normalized);
        if ($prefix !== null && isset(self::BRAND_BY_PREFIX[$prefix])) {
            return self::BRAND_BY_PREFIX[$prefix];
        }

        $fromEnglish = self::translateEnglishMessage($message);
        if ($fromEnglish !== null) {
            return $fromEnglish;
        }

        return trim((string) $message);
    }

    /**
     * Extrai mensagem e código da bandeira de um JSON de resposta (topo ou authorization.brand).
     *
     * @param array<string, mixed>|null $data
     * @return array{0: ?string, 1: ?string} [brandMessage, brandReturnCode]
     */
    public static function extractBrandFromResponse(?array $data): array
    {
        if ($data === null) {
            return [null, null];
        }

        $brand = null;
        if (isset($data['brand']) && is_array($data['brand'])) {
            $brand = $data['brand'];
        } elseif (
            isset($data['authorization'])
            && is_array($data['authorization'])
            && isset($data['authorization']['brand'])
            && is_array($data['authorization']['brand'])
        ) {
            $brand = $data['authorization']['brand'];
        }

        if ($brand === null) {
            return [null, null];
        }

        $message = $brand['returnMessage'] ?? $brand['message'] ?? null;
        $code = isset($brand['returnCode']) ? (string) $brand['returnCode'] : null;

        return [
            is_string($message) && !self::isBlank($message) ? $message : null,
            $code !== null && !self::isBlank($code) ? $code : null,
        ];
    }

    /**
     * @return array{returnCode: ?string, returnMessage: ?string, message_pt: ?string}
     */
    public static function toReturnFields(
        ?string $returnCode,
        ?string $returnMessage,
        string $context = self::CONTEXT_TRANSACTION,
        ?string $brandMessage = null,
        ?string $brandReturnCode = null,
    ): array {
        return [
            'returnCode' => $returnCode,
            'returnMessage' => $returnMessage,
            'message_pt' => self::translate(
                $returnCode,
                $returnMessage,
                $context,
                $brandMessage,
                $brandReturnCode
            ),
        ];
    }

    /**
     * @return array{name: ?string, message: ?string, returnCode: ?string, returnMessage: ?string, message_pt: ?string}
     */
    public static function toBrandFields(
        ?string $name,
        ?string $message,
        ?string $returnCode = null,
        ?string $returnMessage = null,
    ): array {
        $text = !self::isBlank($returnMessage) ? $returnMessage : $message;

        return [
            'name' => $name,
            'message' => $text,
            'returnCode' => $returnCode,
            'returnMessage' => $returnMessage,
            'message_pt' => self::translateBrand($text, $returnCode),
        ];
    }

    private static function translateEnglishMessage(?string $message): ?string
    {
        if (self::isBlank($message)) {
            return null;
        }

        $normalized = self::normalizeMessage((string) $message);
        if (isset(self::ENGLISH_MESSAGES[$normalized])) {
            return self::ENGLISH_MESSAGES[$normalized];
        }

        $prefix = self::brandPrefix($normalized);
        if ($prefix !== null && isset(self::ENGLISH_MESSAGES[$prefix])) {
            return self::ENGLISH_MESSAGES[$prefix];
        }

        return null;
    }

    /**
     * @param array<int|string, string> $catalog
     */
    private static function lookupByCode(array $catalog, ?string $code): ?string
    {
        if (self::isBlank($code)) {
            return null;
        }

        $code = trim((string) $code);
        if (isset($catalog[$code])) {
            return $catalog[$code];
        }

        $trimmed = ltrim($code, '0');
        if ($trimmed !== '' && isset($catalog[$trimmed])) {
            return $catalog[$trimmed];
        }

        $padded = str_pad($code, 2, '0', STR_PAD_LEFT);
        if (isset($catalog[$padded])) {
            return $catalog[$padded];
        }

        return null;
    }

    private static function lookupBrandByCode(?string $code): ?string
    {
        if (self::isBlank($code)) {
            return null;
        }

        return self::lookupByCode(self::BRAND_BY_CODE, strtoupper(trim((string) $code)));
    }

    private static function normalizeMessage(string $message): string
    {
        $normalized = strtolower(trim($message));
        $normalized = str_replace(["\u{201c}", "\u{201d}", '"', "'"], '', $normalized);
        $normalized = preg_replace('/\s+/', ' ', $normalized) ?? $normalized;
        $normalized = rtrim($normalized, '.;');

        return $normalized;
    }

    private static function brandPrefix(string $normalizedMessage): ?string
    {
        $separator = strpos($normalizedMessage, ':');
        if ($separator === false || $separator === 0) {
            return null;
        }

        return trim(substr($normalizedMessage, 0, $separator));
    }

    private static function isBlank(?string $value): bool
    {
        return $value === null || trim($value) === '';
    }

    /**
     * Mensagens em inglês retornadas pela API (transação, tokenização, criptograma e bandeira).
     *
     * @var array<string, string>
     */
    private const ENGLISH_MESSAGES = [
        'success' => 'Sucesso',
        'failed' => 'Falha',
        'expired card' => 'Cartão expirado',
        'insufficient funds' => 'Saldo insuficiente',
        'transaction not found' => 'Transação não encontrada',
        'transaction previously sent' => 'Transação enviada anteriormente',
        'transaction does not exist' => 'Transação inexistente',
        'contact issuer' => 'Contate o emissor',
        'please contact issuer' => 'Por favor, contate o emissor',
        'unauthorized. contact issuer' => 'Não autorizado. Contate o emissor',
        'unauthorized. contact issuer (insufficient funds)' => 'Não autorizado. Contate o emissor (saldo insuficiente)',
        'unauthorized. contact issuer. (insufficient funds)' => 'Não autorizado. Contate o emissor (saldo insuficiente)',
        'unauthorized. transaction cannot be resubmitted. contact issuer' => 'Não autorizado. A transação não pode ser reenviada. Contate o emissor',
        'expired card. transaction cannot be resubmitted. contact issuer' => 'Cartão expirado. A transação não pode ser reenviada. Contate o emissor',
        'transaction not allowed for the issuer. contact rede' => 'Transação não permitida para o emissor. Contate a Rede',
        'error in reported data. try again' => 'Erro nos dados informados. Tente novamente',
        'affiliation: invalid merchant' => 'Filiação: estabelecimento inválido',
        'affiliation: invalid merchant.' => 'Filiação: estabelecimento inválido',
        'transaction not allowed for this product or service' => 'Transação não permitida para este produto ou serviço',
        'communication failure. try again' => 'Falha na comunicação. Tente novamente',
        'unauthorized. problems on the card, contact the issuer' => 'Não autorizado. Problemas no cartão, contate o emissor',
        'unauthorized. check the situation of the store with the issuer' => 'Não autorizado. Verifique a situação da loja com o emissor',
        'unauthorized. please try again' => 'Não autorizado. Por favor, tente novamente',
        'unauthorized. restricted card' => 'Não autorizado. Cartão restrito',
        'error in issuer processing. please try again' => 'Erro no processamento do emissor. Por favor, tente novamente',
        'unauthorized. value not allowed for this type of card' => 'Não autorizado. Valor não permitido para este tipo de cartão',
        'unauthorized. nonexistent card' => 'Não autorizado. Cartão inexistente',
        'unauthorized. transaction type not allowed for this card' => 'Não autorizado. Tipo de transação não permitido para este cartão',
        'unauthorized. insufficient funds' => 'Não autorizado. Saldo insuficiente',
        'unauthorized. expiry date expired' => 'Não autorizado. Data de validade expirada',
        'unauthorized. identified moderate risk by the issuer' => 'Não autorizado. Risco moderado identificado pelo emissor',
        'unauthorized. the card does not belong to the payment network' => 'Não autorizado. O cartão não pertence à rede de pagamento',
        'unauthorized. exceeded the limit of transactions allowed in the period' => 'Não autorizado. Limite de transações permitidas no período foi excedido',
        'unauthorized. please contact the card issuer' => 'Não autorizado. Por favor, contate o emissor do cartão',
        'unauthorized. card locked' => 'Não autorizado. Cartão bloqueado',
        'unauthorized. invalid security code' => 'Não autorizado. Código de segurança inválido',
        'error processing. please try again' => 'Erro no processamento. Por favor, tente novamente',
        'unauthorized. bearer requested the end of the recurrences in the issuer' => 'Não autorizado. O portador solicitou o encerramento das recorrências no emissor',
        'unauthorized. contact rede' => 'Não autorizado. Contate a Rede',
        'cardholder not registered in the issuer\'s authentication program' => 'Portador não registrado no programa de autenticação do emissor',
        'no further refund allowed' => 'Não são permitidos mais estornos',
        'refund not allowed. chargeback requested' => 'Estorno não permitido. Chargeback solicitado',
        'unsuccessful. please contact rede' => 'Sem sucesso. Por favor, contate a Rede',
        'zero dollar transaction not allowed for this card' => 'Transação Zero Dollar não permitida para este cartão',
        'cvc2 required for zero dollar transaction' => 'CVC2 exigido para transação Zero Dollar',
        'zero dollar transaction success' => 'Transação Zero Dollar aprovada',
        'zero dollar transaction denied' => 'Transação Zero Dollar negada',
        'transaction request with authentication received. redirect url sent' => 'Pedido de transação com autenticação recebido. URL de redirecionamento enviada',
        'redirect to 3ds' => 'Redirecionar para 3DS',
        'product or service disabled for this merchant. contact rede' => 'Produto ou serviço desabilitado para este estabelecimento. Contate a Rede',
        'operation not allowed for this transaction' => 'Operação não permitida para esta transação',
        'sum of amount refunds greater than the transaction amount' => 'Soma dos valores de estorno supera o valor da transação',
        'partial refund not available' => 'Estorno parcial não disponível',
        'pv with invalid ip origin' => 'PV com IP de origem inválido',
        'deny category 01: this card should not be used' => 'Negativa de categoria 01: este cartão não deve ser usado novamente',
        'deny category 02: this card should not be used in this pv' => 'Negativa de categoria 02: este cartão não deve ser usado neste PV',
        'deny category 03: no cards must be used in this pv' => 'Negativa de categoria 03: nenhum cartão deve ser usado neste PV',
        'deny category 03: this card should not be used in this pv' => 'Negativa de categoria 03: este cartão não deve ser usado neste PV',
        'callback url: required parameter missing' => 'Callback URL: parâmetro obrigatório ausente',
        'authorization token: required parameter missing' => 'Token de autorização: parâmetro obrigatório ausente',
        'authorization type: required parameter missing' => 'Tipo de autorização: parâmetro obrigatório ausente',
        'authorization type: invalid parameter format' => 'Tipo de autorização: formato do parâmetro inválido',
        'authorization token: invalid parameter format' => 'Token de autorização: formato do parâmetro inválido',
        'callback url characters exceeded 500' => 'Callback URL: limite de 500 caracteres excedido',
        'callback url invalid format (https required)' => 'Callback URL: formato inválido (https obrigatório)',
        'qrcode expired' => 'QR Code expirado',
        'qrcode not processed. try again' => 'QR Code não processado. Tente novamente',
        'qrcode: expiration date invalid size' => 'QR Code: tamanho inválido do campo Expiration Date',
        'qrcode: expiration date parameter missing' => 'QR Code: campo Expiration Date não foi informado',
        'qrcode: expiration date invalid parameter value' => 'QR Code: valor inválido no campo Expiration Date',
        'qrcode: expiration date invalid format' => 'QR Code: formato inválido do campo Expiration Date',
        'error generating qrcode image. please use the get transaction for this operation' => 'Erro na geração da imagem do QR Code. Use a consulta da transação para obter essa informação',
        'error generating qrcode image. please try again' => 'Erro na geração da imagem do QR Code. Tente novamente',
        'error generating qr code image. please try again' => 'Erro na geração da imagem do QR Code. Tente novamente',
        'qrcode not generated, please contact rede' => 'QR Code não gerado, contate a Rede',
        'invalid pix key' => 'Chave Pix inválida',
        'error, not generated. try again' => 'Erro na geração. Tente novamente',
        'fail qrcode generate, please try again' => 'Falha na geração do QR Code, tente novamente',
        'unsucessful. please contact rede' => 'Sem sucesso. Por favor, contate a Rede',
        'unknown pix key' => 'Chave Pix desconhecida',
        'unsucessful. try again later' => 'Sem sucesso. Tente novamente mais tarde',
        'unavailable. please try again later' => 'Indisponível. Tente novamente mais tarde',
        'service not authorized' => 'Serviço não autorizado',
        'comunication failure. try again later' => 'Falha na comunicação. Tente novamente mais tarde',
        'devolution not confirmed' => 'Devolução não confirmada',
        'incorrect devolution data' => 'Dados de devolução incorretos. Revise os dados da transação e tente novamente',
        'devolution blocked' => 'Devolução bloqueada. Tente novamente',
        'tokenizationid: required parameter missing' => 'TokenizationId: parâmetro obrigatório ausente',
        'tokenizationid: invalid guid value' => 'TokenizationId: valor GUID inválido',
        'there is no data with the given guid' => 'Não há dados para o GUID informado',
        'email: required parameter missing' => 'E-mail: parâmetro obrigatório ausente',
        'email: invalid parameter size' => 'E-mail: tamanho do parâmetro inválido',
        'email: invalid parameter format' => 'E-mail: formato do parâmetro inválido',
        'cardnumber: required parameter missing' => 'Número do cartão: parâmetro obrigatório ausente',
        'cardnumber: invalid parameter size' => 'Número do cartão: tamanho do parâmetro inválido',
        'cardnumber: invalid parameter format' => 'Número do cartão: formato do parâmetro inválido',
        'expirationmonth: required parameter missing' => 'Mês de expiração: parâmetro obrigatório ausente',
        'expirationmonth: invalid parameter value' => 'Mês de expiração: valor do parâmetro inválido',
        'expirationmonth: invalid parameter format' => 'Mês de expiração: formato do parâmetro inválido',
        'expirationyear: required parameter missing' => 'Ano de expiração: parâmetro obrigatório ausente',
        'expirationyear: invalid parameter size' => 'Ano de expiração: tamanho do parâmetro inválido',
        'expirationyear: invalid parameter format' => 'Ano de expiração: formato do parâmetro inválido',
        'cardholdername: required parameter missing' => 'Nome do portador: parâmetro obrigatório ausente',
        'cardholdername: invalid parameter size' => 'Nome do portador: tamanho do parâmetro inválido',
        'cardholdername: invalid parameter format' => 'Nome do portador: formato do parâmetro inválido',
        'securitycode: required parameter missing' => 'Código de segurança: parâmetro obrigatório ausente',
        'securitycode: invalid parameter size' => 'Código de segurança: tamanho do parâmetro inválido',
        'securitycode: invalid parameter format' => 'Código de segurança: formato do parâmetro inválido',
        'service not enabled for this establishment' => 'Serviço não habilitado para este estabelecimento',
        'affiliation: invalid parameter size' => 'Filiação: tamanho do parâmetro inválido',
        'affiliation: invalid parameter format' => 'Filiação: formato do parâmetro inválido',
        'affiliation: required parameter missing' => 'Filiação: parâmetro obrigatório ausente',
        'card is from a brand not enabled for tokenization' => 'Cartão de bandeira não habilitada para tokenização',
        'url: required parameter missing' => 'URL: parâmetro obrigatório ausente',
        'service temporarily unavailable' => 'Serviço temporariamente indisponível',
        'declined: this card is considered ineligible for tokenization at this moment' => 'Recusado: este cartão é considerado inelegível para tokenização no momento',
        'notallowed: this card is considered ineligible for tokenization at this moment' => 'Não permitido: este cartão é considerado inelegível para tokenização no momento',
        'tokencryptogram unavailable. check the token status' => 'Criptograma indisponível. Verifique o status do token',
        'cryptogram token unavailable. check the token status' => 'Criptograma indisponível. Verifique o status do token',
        'notallowed: this affiliation is not valid (inactive/not found)' => 'Não permitido: esta filiação não é válida (inativa/não encontrada)',
        'internal error ocurred. please, contact rede' => 'Erro interno. Por favor, contate a Rede',
        'internal error occurred. please contact rede' => 'Erro interno. Por favor, contate a Rede',
        'storagecard: required parameter missing' => 'storageCard: parâmetro obrigatório ausente',
        'storagecard: invalid parameter format' => 'storageCard: formato do parâmetro inválido',
        'subscription: invalid parameter format' => 'subscription: formato do parâmetro inválido',
        'tokenizationstatus: required parameter missing' => 'TokenizationStatus: parâmetro obrigatório ausente',
        'tokenizationstatus: invalid value' => 'TokenizationStatus: valor inválido',
        'reason: required parameter missing' => 'Motivo: parâmetro obrigatório ausente',
        'reason: invalid value' => 'Motivo: valor inválido',
        'token: required parameter missing' => 'Token: parâmetro obrigatório ausente',
        'token: invalid token' => 'Token inválido',
        'card not allowed' => 'Cartão não permitido',
        'not enough balance' => 'Saldo insuficiente',
        'required parameter missing' => 'Parâmetro obrigatório ausente',
        'invalid parameter size' => 'Tamanho do parâmetro inválido',
        'invalid parameter format' => 'Formato do parâmetro inválido',
        'invalid parameter value' => 'Valor do parâmetro inválido',
        'refused' => 'Não autorizada',
        'invalid pin' => 'Senha inválida',
        'transaction not permitted to cardholder. do not retry' => 'Transação não permitida para o cartão - não tente novamente',
        'unauthorized transaction. do not try again' => 'Transação não permitida - não tente novamente',
        'transaction not permitted to cardholder' => 'Não permitida para o cartão',
        'format error. verify card data' => 'Verifique os dados do cartão',
        'invalid card. do not retry' => 'Erro no cartão – não tente novamente',
        'please, retry this transaction' => 'Refazer a transação',
        'contact card issuer' => 'Contate a central do seu cartão',
        'function not supported. do not retry' => 'Função não suportada - não tente novamente',
        'transaction amount no permited. do not retry' => 'Valor da transação não permitido - não tente novamente',
        'invalid pin. contact card issuer' => 'Senha inválida. Contate a central do seu cartão',
        'transaction amount no permited. contact card issuer' => 'Valor excedido. Contate a central do seu cartão',
        'exceeds withdrawal limit. contact card issuer' => 'Quantidade de saques excedida. Contate a central do seu cartão',
        'format error. do not try again (invalid account)' => 'Conta inválida - não tente novamente',
        'card not initialized' => 'Desbloqueie o cartão',
        'error. retry transaction' => 'Falha de comunicação - tente mais tarde',
        'format error. do not retry (authorization amount differs' => 'Valor diferente da pré autorização - não tente novamente',
        'format error. do not retry (authorization amount differs)' => 'Valor diferente da pré autorização - não tente novamente',
        'not supported. submit transaction as credit' => 'Utilize função crédito',
        'not supported. submit transaction as debit' => 'Utilize função débito',
        'not supported. submit transaction as voucher' => 'Utilize função voucher',
        'contact card issuer. do not retry' => 'Contate a central do seu cartão - não tente novamente',
        'invalid card number. do not retry' => 'Dados do cartão inválido - não tente novamente',
        'withdrawal not permited. do no retry' => 'Saque não disponível - não tente novamente',
        'withdrawal not permited. do not retry' => 'Saque não disponível - não tente novamente',
        'recurring payment not permited. do not retry' => 'Suspensão de pagamento recorrente para serviço - não tente novamente',
        'id validation failure' => 'Falha na verificação do id',
        'use the chip' => 'Utilize o chip',
        'unauthorized transaction' => 'Transação não autorizada',
        'invalid account. do not try again' => 'Conta inválida - não tente novamente',
        'invalid authorization lifecycle' => 'Ciclo de vida da autorização inválido',
        'invalid pin. try again' => 'Senha inválida. Tente novamente',
        'pin data required' => 'Senha requerida',
        'no financial impact' => 'Sem impacto financeiro',
        'fraud/security' => 'Fraude ou restrição de segurança identificada',
        'unauthorized transaction, try again' => 'Transação não autorizada, tente novamente',
        'invalid pin. do not retry' => 'Senha inválida - não tente novamente',
        'function not supported. do not retry (domestic transaction only)' => 'Função não suportada. Não tente novamente',
        'limit exceed' => 'Limite excedido',
        'invalid account' => 'Conta inválida',
        'declined by rede: issuer will never approve' => 'Recusado pela Rede: Emissor nunca aprovará',
        'declined by rede: excessive reattempts' => 'Recusado pela Rede: Retentativas excessivas',
        'declined by rede: attention – verify your data' => 'Recusado pela Rede: Atenção – verifique seus dados',
        'declined by rede: attention - verify your data' => 'Recusado pela Rede: Atenção – verifique seus dados',
        'declined by rede: subseller is not allowed to operate' => 'Recusado pela Rede: Subseller não é autorizado para operar',
        'declined by rede: policy. merchant not allowed to operate' => 'Recusado pela Rede: Política. Estabelecimento não é autorizado para operar',
        'declined by rede: high risk mcc not allowed to operate' => 'Recusado pela Rede: MCC de alto risco não é autorizado para operar',
        'declined by rede: excessive transactions denied' => 'Recusado pela Rede: Excesso de transações negadas',
        'declined by rede: credit risk' => 'A venda não foi aprovada nesta tentativa por critérios automáticos de risco de crédito',
        'declined by rede: contact us' => 'Recusado pela Rede: Contate-nos',
    ];

    /**
     * Códigos de transação, captura, cancelamento, 3DS e Pix.
     *
     * @var array<int|string, string>
     */
    private const TRANSACTION_BY_CODE = [
        '00' => 'Sucesso',
        '1' => 'Parâmetro enviado com tamanho inválido',
        '2' => 'Formato do parâmetro inválido',
        '3' => 'Parâmetro obrigatório ausente',
        '4' => 'Parâmetro enviado com tamanho inválido',
        '5' => 'Formato do parâmetro inválido',
        '6' => 'Parâmetro enviado com tamanho inválido',
        '7' => 'Formato do parâmetro inválido',
        '8' => 'Parâmetro obrigatório ausente',
        '9' => 'Parâmetro enviado com tamanho inválido',
        '10' => 'Formato do parâmetro inválido',
        '11' => 'Formato do parâmetro inválido',
        '12' => 'Parâmetro enviado com tamanho inválido',
        '13' => 'Formato do parâmetro inválido',
        '14' => 'Parâmetro obrigatório ausente',
        '15' => 'Parâmetro enviado com tamanho inválido',
        '16' => 'Formato do parâmetro inválido',
        '17' => 'Parâmetro enviado com tamanho inválido',
        '18' => 'Formato do parâmetro inválido',
        '19' => 'Parâmetro enviado com tamanho inválido',
        '20' => 'Formato do parâmetro inválido',
        '21' => 'Parâmetro obrigatório para Visa ausente',
        '22' => 'Parâmetro obrigatório ausente',
        '23' => 'Formato do parâmetro inválido',
        '24' => 'Parâmetro enviado com tamanho inválido',
        '25' => 'Formato do parâmetro inválido',
        '26' => 'Parâmetro obrigatório ausente',
        '27' => 'Parâmetro cavv ou eci ausente',
        '28' => 'Parâmetro enviado com tamanho inválido',
        '29' => 'Formato do parâmetro inválido',
        '30' => 'Parâmetro obrigatório ausente',
        '31' => 'Parâmetro enviado com tamanho inválido',
        '32' => 'Formato do parâmetro inválido',
        '33' => 'Formato do parâmetro inválido',
        '34' => 'Formato do parâmetro inválido',
        '35' => 'Parâmetro obrigatório ausente',
        '36' => 'Parâmetro enviado com tamanho inválido',
        '37' => 'Formato do parâmetro inválido',
        '38' => 'Parâmetro obrigatório ausente',
        '39' => 'Parâmetro enviado com tamanho inválido',
        '40' => 'Formato do parâmetro inválido',
        '41' => 'Parâmetro obrigatório ausente',
        '42' => 'Número de pedido já existente',
        '43' => 'Parâmetro enviado com tamanho inválido',
        '44' => 'Formato do parâmetro inválido',
        '45' => 'Parâmetro obrigatório ausente',
        '46' => 'Quantidade de parcelas não corresponde à transação autorizada',
        '47' => 'Formato do parâmetro inválido',
        '48' => 'Parâmetro enviado com tamanho inválido',
        '49' => 'O valor da transação excede o valor autorizado',
        '50' => 'Formato do parâmetro inválido',
        '51' => 'Produto ou serviço desabilitado para este estabelecimento. Contate a Rede',
        '53' => 'Transação não permitida para o emissor. Contate a Rede',
        '54' => 'Parâmetro não permitido para esta transação',
        '55' => 'Parâmetro enviado com tamanho inválido',
        '56' => 'Erro nos dados informados. Tente novamente',
        '57' => 'Filiação: estabelecimento inválido',
        '58' => 'Não autorizado. Contate o emissor',
        '59' => 'Formato do parâmetro inválido',
        '60' => 'Parâmetro enviado com tamanho inválido',
        '61' => 'Formato do parâmetro inválido',
        '63' => 'Produto não habilitado',
        '64' => 'Transação não processada. Tente novamente',
        '65' => 'Chave de integração ausente',
        '66' => 'Parâmetro enviado com tamanho inválido',
        '67' => 'Formato do parâmetro inválido',
        '68' => 'Parâmetro obrigatório ausente',
        '69' => 'Transação não permitida para este produto ou serviço',
        '70' => 'Parâmetro enviado com tamanho inválido',
        '71' => 'Formato do parâmetro inválido',
        '72' => 'Contate o emissor',
        '73' => 'Parâmetro obrigatório ausente',
        '74' => 'Falha na comunicação. Tente novamente',
        '75' => 'Parâmetro não deve ser enviado para este tipo de transação',
        '76' => 'Formato do parâmetro inválido',
        '78' => 'Transação inexistente',
        '79' => 'Cartão expirado. A transação não pode ser reenviada. Contate o emissor',
        '80' => 'Não autorizado. Contate o emissor (saldo insuficiente)',
        '82' => 'Transação não autorizada para cartão de débito',
        '83' => 'Não autorizado. Contate o emissor',
        '84' => 'Não autorizado. A transação não pode ser reenviada. Contate o emissor',
        '85' => 'Por favor, contate o emissor',
        '86' => 'Cartão expirado',
        '87' => 'Campo tid ou reference não está preenchido',
        '88' => 'Estabelecimento não homologado. Regularize o site e contate a Rede para voltar a transacionar',
        '89' => 'Chave de integração inválida',
        '97' => 'Parâmetro enviado com tamanho inválido',
        '98' => 'Formato do parâmetro inválido',
        '99' => 'Formato do parâmetro inválido',
        '100' => 'Formato do parâmetro inválido',
        '101' => 'Não autorizado. Problemas no cartão, contate o emissor',
        '102' => 'Não autorizado. Verifique a situação da loja com o emissor',
        '103' => 'Não autorizado. Por favor, tente novamente',
        '104' => 'Não autorizado. Por favor, tente novamente',
        '105' => 'Não autorizado. Cartão restrito',
        '106' => 'Erro no processamento do emissor. Por favor, tente novamente',
        '107' => 'Por favor, tente novamente',
        '108' => 'Não autorizado. Valor não permitido para este tipo de cartão',
        '109' => 'Não autorizado. Cartão inexistente',
        '110' => 'Não autorizado. Tipo de transação não permitido para este cartão',
        '111' => 'Não autorizado. Saldo insuficiente',
        '112' => 'Não autorizado. Data de validade expirada',
        '113' => 'Não autorizado. Risco moderado identificado pelo emissor',
        '114' => 'Não autorizado. O cartão não pertence à rede de pagamento',
        '115' => 'Não autorizado. Limite de transações permitidas no período foi excedido',
        '116' => 'Não autorizado. Por favor, contate o emissor do cartão',
        '117' => 'Transação não encontrada',
        '118' => 'Não autorizado. Cartão bloqueado',
        '119' => 'Não autorizado. Código de segurança inválido',
        '121' => 'Erro no processamento. Por favor, tente novamente',
        '122' => 'Transação enviada anteriormente',
        '123' => 'Não autorizado. O portador solicitou o encerramento das recorrências no emissor',
        '124' => 'Não autorizado. Contate a Rede',
        '132' => 'Parâmetro enviado com tamanho inválido',
        '133' => 'Valor do parâmetro inválido',
        '150' => 'Tempo esgotado. Tente novamente',
        '151' => 'Valor do parâmetro maior do que o permitido',
        '153' => 'Valor do parâmetro inválido',
        '154' => 'Formato do parâmetro inválido',
        '155' => 'Parâmetro obrigatório ausente',
        '156' => 'Parâmetro enviado com tamanho inválido',
        '157' => 'Parâmetro obrigatório ausente',
        '158' => 'Valor não permitido para esta transação',
        '159' => 'Parâmetro enviado com tamanho inválido',
        '160' => 'Parâmetro obrigatório ausente',
        '161' => 'Formato do parâmetro inválido',
        '167' => 'Pedido JSON inválido',
        '169' => 'Content-Type inválido',
        '170' => 'Transação Zero Dollar não permitida para este cartão',
        '171' => 'Operação não permitida para esta transação',
        '172' => 'CVC2 exigido para transação Zero Dollar',
        '173' => 'Autorização expirou',
        '174' => 'Transação Zero Dollar aprovada',
        '175' => 'Transação Zero Dollar negada',
        '176' => 'Parâmetro obrigatório ausente',
        '200' => 'Autenticação realizada com sucesso',
        '201' => 'Autenticação não exigida',
        '202' => 'Portador não autenticado',
        '203' => 'Serviço não habilitado. Por favor, contate a Rede',
        '204' => 'Portador não registrado no programa de autenticação do emissor',
        '220' => 'Pedido de transação com autenticação recebido. URL de redirecionamento enviada',
        '250' => 'Parâmetro obrigatório ausente',
        '251' => 'Formato do parâmetro inválido',
        '252' => 'Parâmetro obrigatório ausente',
        '253' => 'Parâmetro enviado com tamanho inválido',
        '254' => 'Formato do parâmetro inválido',
        '255' => 'Parâmetro obrigatório ausente',
        '256' => 'Parâmetro enviado com tamanho inválido',
        '257' => 'Formato do parâmetro inválido',
        '258' => 'Parâmetro obrigatório ausente',
        '259' => 'Parâmetro obrigatório ausente',
        '260' => 'Parâmetro obrigatório ausente',
        '261' => 'Parâmetro obrigatório ausente',
        '269' => 'ChallengePreference: formato do parâmetro inválido',
        '351' => 'Cancelamento não permitido',
        '353' => 'Transação não encontrada',
        '354' => 'Período de estorno expirado',
        '355' => 'Transação já cancelada',
        '357' => 'Soma dos valores de estorno supera o valor da transação',
        '358' => 'Soma dos valores de estorno supera o valor processado disponível para estorno',
        '359' => 'Estorno realizado com sucesso',
        '360' => 'Pedido de estorno realizado com sucesso',
        '362' => 'Estorno não encontrado',
        '363' => 'Callback URL: limite de caracteres excedido',
        '365' => 'Estorno parcial não disponível',
        '368' => 'Sem sucesso. Por favor, tente novamente',
        '369' => 'Estorno não encontrado',
        '370' => 'Pedido falhou. Contate a Rede',
        '371' => 'Transação não disponível para estorno. Tente novamente em algumas horas',
        '372' => 'Callback URL: formato inválido (https obrigatório)',
        '373' => 'Não são permitidos mais estornos',
        '374' => 'Estorno não permitido. Chargeback solicitado',
        '898' => 'PV com IP de origem inválido',
        '899' => 'Sem sucesso. Por favor, contate a Rede',
        'S01' => 'Callback URL: parâmetro obrigatório ausente',
        'S02' => 'Token de autorização: parâmetro obrigatório ausente',
        'S03' => 'Tipo de autorização: parâmetro obrigatório ausente',
        'S04' => 'Tipo de autorização: formato do parâmetro inválido',
        'S05' => 'Token de autorização: formato do parâmetro inválido',
        '1002' => 'Parâmetro enviado com tamanho inválido',
        '1003' => 'Parâmetro obrigatório ausente',
        '1018' => 'Parâmetro enviado com tamanho inválido',
        '1019' => 'Parâmetro obrigatório ausente',
        '1020' => 'Formato do parâmetro inválido',
        '1021' => 'Parâmetro enviado com tamanho inválido',
        '1023' => 'Formato do parâmetro inválido',
        '1027' => 'Parâmetro enviado com tamanho inválido',
        '1030' => 'Parâmetro enviado com tamanho inválido',
        '1032' => 'Parâmetro enviado com tamanho inválido',
        '1034' => 'Parâmetro enviado com tamanho inválido',
        '1036' => 'Parâmetro enviado com tamanho inválido',
        '1038' => 'Parâmetro enviado com tamanho inválido',
        '3000' => 'ColorDepth: parâmetro obrigatório ausente',
        '3001' => 'DeviceType3ds: parâmetro obrigatório ausente',
        '3002' => 'JavaEnabled: parâmetro obrigatório ausente',
        '3003' => 'Language: parâmetro obrigatório ausente',
        '3004' => 'TimeZoneOffset: parâmetro obrigatório ausente',
        '3005' => 'ScreenHeight: parâmetro obrigatório ausente',
        '3006' => 'ScreenWidth: parâmetro obrigatório ausente',
        '3007' => 'ColorDepth: tamanho do parâmetro inválido',
        '3008' => 'DeviceType3ds: tamanho do parâmetro inválido',
        '3009' => 'Language: tamanho do parâmetro inválido',
        '3010' => 'TimeZoneOffset: tamanho do parâmetro inválido',
        '3011' => 'ScreenHeight: tamanho do parâmetro inválido',
        '3012' => 'ScreenWidth: formato do parâmetro inválido',
        '3013' => 'ColorDepth: formato do parâmetro inválido',
        '3014' => 'DeviceType3ds: formato do parâmetro inválido',
        '3015' => 'JavaEnabled: formato do parâmetro inválido',
        '3016' => 'Language: formato do parâmetro inválido',
        '3017' => 'TimeZoneOffset: formato do parâmetro inválido',
        '3018' => 'ScreenHeight: formato do parâmetro inválido',
        '3019' => 'ScreenWidth: formato do parâmetro inválido',
        '3020' => 'Parâmetro enviado com tamanho inválido',
        '3025' => 'Negativa de categoria 01: este cartão não deve ser usado novamente',
        '3026' => 'Negativa de categoria 02: este cartão não deve ser usado neste PV',
        '3027' => 'Negativa de categoria 03: nenhum cartão deve ser usado neste PV',
        '3028' => 'Parâmetro obrigatório ausente',
        '3029' => 'Parâmetro enviado com tamanho inválido',
        '3030' => 'Formato do parâmetro inválido',
        '3031' => 'Parâmetro obrigatório ausente',
        '3032' => 'Parâmetro enviado com tamanho inválido',
        '3033' => 'Parâmetro enviado com tamanho inválido',
        '3034' => 'Parâmetro enviado com tamanho inválido',
        '3035' => 'Formato do parâmetro inválido',
        '3036' => 'QR Code expirado',
        '3052' => 'Parâmetro obrigatório ausente',
        '3053' => 'Formato do parâmetro inválido',
        '3054' => 'Parâmetro enviado com tamanho inválido',
        '3055' => 'Parâmetro não permitido para esta transação',
        '3056' => 'Parâmetro não permitido para esta transação',
        '3064' => 'Parâmetro enviado com tamanho inválido',
        '3065' => 'Formato do parâmetro inválido',
        '3066' => 'Parâmetro obrigatório ausente',
        '3067' => 'Parâmetro obrigatório ausente',
        '3068' => 'Parâmetro obrigatório ausente',
        '3069' => 'Formato do parâmetro inválido',
        '3070' => 'Parâmetro enviado com tamanho inválido',
        '3076' => 'QR Code: campo Expiration Date não foi informado',
        '3077' => 'QR Code: valor inválido no campo Expiration Date',
        '3078' => 'QR Code: formato inválido do campo Expiration Date',
        '3079' => 'QR Code não processado. Tente novamente',
        '3081' => 'QR Code: tamanho inválido do campo Expiration Date',
        '3084' => 'Erro na geração da imagem do QR Code. Use a consulta da transação para obter essa informação',
        '3085' => 'Erro na geração da imagem do QR Code. Tente novamente',
        '3089' => 'QR Code não gerado, contate a Rede',
        '3090' => 'Chave Pix inválida',
        '3091' => 'Erro na devolução. Tente novamente',
        '3092' => 'Falha na geração do QR Code, tente novamente',
        '3094' => 'Sem sucesso. Por favor, contate a Rede',
        '3095' => 'Chave Pix desconhecida',
        '3096' => 'Sem sucesso. Tente novamente mais tarde',
        '3097' => 'Indisponível. Tente novamente mais tarde',
        '3098' => 'Serviço não autorizado',
        '3099' => 'Falha na comunicação. Tente novamente mais tarde',
        '3100' => 'Formato do parâmetro inválido',
        '3101' => 'Parâmetro enviado com tamanho inválido',
        '3102' => 'Formato do parâmetro inválido',
        '3103' => 'Parâmetro enviado com tamanho inválido',
        '3104' => 'Formato do parâmetro inválido',
        '3105' => 'Formato do parâmetro inválido',
        '3106' => 'Parâmetro enviado com tamanho inválido',
        '3107' => 'Parâmetro obrigatório ausente',
        '3108' => 'Parâmetro obrigatório ausente',
        '3109' => 'Parâmetro obrigatório ausente',
        '3110' => 'Parâmetro obrigatório ausente',
        '3111' => 'Parâmetro obrigatório ausente',
        '3112' => 'Parâmetro não permitido para esta transação',
        '3113' => 'Parâmetro enviado com tamanho inválido',
        '3114' => 'Formato do parâmetro inválido',
        '3115' => 'Parâmetro enviado com tamanho inválido',
        '3116' => 'Formato do parâmetro inválido',
        '3117' => 'Parâmetro enviado com tamanho inválido',
        '3118' => 'Formato do parâmetro inválido',
        '3119' => 'Formato do parâmetro inválido',
        '3120' => 'Parâmetro enviado com tamanho inválido',
        '3121' => 'Valor inválido',
        '3122' => 'Valor inválido',
        '3123' => 'O processo de devolução não foi concluído com sucesso. Por favor, repita a solicitação',
        '3125' => 'Dados de devolução incorretos. Revise os dados da transação e tente novamente',
        '3128' => 'Devolução bloqueada. Tente novamente',
        '3130' => 'Formato do parâmetro inválido',
        '3131' => 'Tamanho do parâmetro inválido',
        '3132' => 'Tamanho do parâmetro inválido',
        '3133' => 'Formato do parâmetro inválido',
    ];

    /**
     * Códigos do Token Requestor (tokenização, criptograma e gestão do token).
     *
     * @var array<int|string, string>
     */
    private const TOKENIZATION_BY_CODE = [
        '00' => 'Sucesso',
        '01' => 'TokenizationId: parâmetro obrigatório ausente',
        '02' => 'TokenizationId: valor GUID inválido',
        '03' => 'Não há dados para o GUID informado',
        '04' => 'E-mail: parâmetro obrigatório ausente',
        '05' => 'E-mail: tamanho do parâmetro inválido',
        '06' => 'E-mail: formato do parâmetro inválido',
        '07' => 'Número do cartão: parâmetro obrigatório ausente',
        '08' => 'Número do cartão: tamanho do parâmetro inválido',
        '09' => 'Número do cartão: formato do parâmetro inválido',
        '10' => 'Mês de expiração: parâmetro obrigatório ausente',
        '11' => 'Mês de expiração: valor do parâmetro inválido',
        '12' => 'Mês de expiração: formato do parâmetro inválido',
        '13' => 'Ano de expiração: parâmetro obrigatório ausente',
        '14' => 'Ano de expiração: tamanho do parâmetro inválido',
        '15' => 'Ano de expiração: formato do parâmetro inválido',
        '16' => 'Nome do portador: parâmetro obrigatório ausente',
        '17' => 'Nome do portador: tamanho do parâmetro inválido',
        '18' => 'Nome do portador: formato do parâmetro inválido',
        '19' => 'Código de segurança: parâmetro obrigatório ausente',
        '20' => 'Código de segurança: tamanho do parâmetro inválido',
        '21' => 'Código de segurança: formato do parâmetro inválido',
        '22' => 'Cartão expirado',
        '23' => 'Serviço não habilitado para este estabelecimento',
        '24' => 'Filiação: tamanho do parâmetro inválido',
        '25' => 'Filiação: formato do parâmetro inválido',
        '26' => 'Filiação: parâmetro obrigatório ausente',
        '27' => 'Cartão de bandeira não habilitada para tokenização',
        '28' => 'URL: parâmetro obrigatório ausente',
        '29' => 'Serviço temporariamente indisponível',
        '30' => 'Recusado: este cartão é considerado inelegível para tokenização no momento',
        '31' => 'Não permitido: este cartão é considerado inelegível para tokenização no momento',
        '33' => 'Falha',
        '34' => 'Token de autorização: parâmetro obrigatório ausente',
        '35' => 'Token de autorização: formato do parâmetro inválido',
        '36' => 'Tipo de autorização: parâmetro obrigatório ausente',
        '37' => 'Tipo de autorização: formato do parâmetro inválido',
        '38' => 'Criptograma indisponível. Verifique o status do token',
        '39' => 'Serviço temporariamente indisponível',
        '40' => 'Tipo de autorização: formato do parâmetro inválido',
        '41' => 'Recusado: este cartão é considerado inelegível para tokenização no momento',
        '42' => 'Não permitido: este cartão é considerado inelegível para tokenização no momento',
        '43' => 'Não permitido: esta filiação não é válida (inativa/não encontrada)',
        '44' => 'Erro interno. Por favor, contate a Rede',
        '45' => 'storageCard: parâmetro obrigatório ausente',
        '46' => 'storageCard: formato do parâmetro inválido',
        '47' => 'subscription: formato do parâmetro inválido',
        '48' => 'TokenizationStatus: parâmetro obrigatório ausente',
        '49' => 'TokenizationStatus: valor inválido',
        '50' => 'Motivo: parâmetro obrigatório ausente',
        '51' => 'Motivo: valor inválido',
        '65' => 'Token: parâmetro obrigatório ausente',
        '89' => 'Token inválido',
    ];

    /**
     * Mensagens completas de erro da bandeira (Visa/Mastercard).
     *
     * @var array<string, string>
     */
    private const BRAND_BY_MESSAGE = [
        'provisiondataexpired: the pan information provided is considered stale' => 'Dados do cartão (PAN) desatualizados',
        'cardverificationfailed: invalid field' => 'Falha na verificação do cartão: campo inválido',
        'cardnoteligible: this card cannot be used for tokenization at this moment' => 'Cartão não elegível para tokenização no momento',
        'cardnotallowed: the requested action is not allowed for a given pan' => 'Ação não permitida para este cartão',
        'declined: this card is considered not eligible for tokenization at this time' => 'Cartão considerado inelegível para tokenização neste momento',
        'notallowed: further operations for this card are no longer allowed. contact your bank to resolve this issue' => 'Operações não são mais permitidas para este cartão. Entre em contato com o banco',
        'cardnotallowed: the maximum number of tokens has been exceeded for the given pan' => 'Número máximo de tokens excedido para este cartão',
        'cardnoteligible: further operations are no longer allowed. please contact your bank to resolve the issue' => 'Operações não são mais permitidas. Entre em contato com o banco',
        'cardverificationfailed: further operations for this card are no longer allowed. contact the bank to resolve this issue' => 'Operações não são mais permitidas para este cartão. Entre em contato com o banco',
        'cardverificationfailed: your request does not have valid set of parameters required to process the business function' => 'A requisição não possui os parâmetros válidos para processar a operação',
        'cardverificationfailed: this card cannot be used for tokenization at this moment' => 'Cartão não pode ser usado para tokenização no momento',
        'declined: visa declined this transaction because this is a case of a duplicate request while another one is inflight' => 'Requisição duplicada: já existe outra solicitação em andamento',
        'declined: further operations are no longer allowed. please contact your bank to resolve the issue' => 'Operações não são mais permitidas. Entre em contato com o banco',
        'invalidparameter: unsupported token' => 'Token não suportado',
        'invalidparameter: your request does not have valid set of parameters required to process the business function' => 'A requisição não possui os parâmetros válidos para processar a operação',
        'failed: the requested action returned an error' => 'A ação solicitada retornou um erro',
        'serviceerror: unknown failure bndrerrorcode in processing the request' => 'Erro desconhecido no processamento da requisição pela bandeira',
        'trconfigissue: input to tokenrequestorid is invalid' => 'tokenRequestorId inválido',
        'trconfigissue: visa declined this transaction. please check the configurations and try again' => 'Visa recusou a transação. Verifique as configurações e tente novamente',
        'unknown: an error has occured' => 'Ocorreu um erro',
        'invalid_pan: the pan information provided is invalid!' => 'Os dados do cartão (PAN) são inválidos',
        'tokenization_ineligible: this card cannot be used for tokenization at this moment' => 'Cartão não elegível para tokenização no momento',
        'pan_ineligible: this card\'s pan is inelegible for tokenization' => 'PAN do cartão inelegível para tokenização',
        'issuer_declined: the issuer declined the tokenization attempt' => 'O emissor recusou a tentativa de tokenização',
        'invalid_state:request cannot be executed due to the incorrect field value' => 'Requisição não pode ser executada devido a valor de campo incorreto',
        'invalid_state: request cannot be executed due to the incorrect field value' => 'Requisição não pode ser executada devido a valor de campo incorreto',
        'card not allowed' => 'Cartão não permitido',
        'not enough balance' => 'Saldo insuficiente',
        'please contact issuer' => 'Contate a central do seu cartão',
        'refused' => 'Não autorizada',
        'invalid pin' => 'Senha inválida',
        'transaction not permitted to cardholder. do not retry' => 'Transação não permitida para o cartão - não tente novamente',
        'unauthorized transaction. do not try again' => 'Transação não permitida - não tente novamente',
        'transaction not permitted to cardholder' => 'Não permitida para o cartão',
        'format error. verify card data' => 'Verifique os dados do cartão',
        'invalid card. do not retry' => 'Erro no cartão – não tente novamente',
        'please, retry this transaction' => 'Refazer a transação',
        'contact card issuer' => 'Contate a central do seu cartão',
        'function not supported. do not retry' => 'Função não suportada - não tente novamente',
        'transaction amount no permited. do not retry' => 'Valor da transação não permitido - não tente novamente',
        'invalid pin. contact card issuer' => 'Excedidas tentativas de senha. Contate a central do seu cartão',
        'transaction amount no permited. contact card issuer' => 'Valor excedido. Contate a central do seu cartão',
        'exceeds withdrawal limit. contact card issuer' => 'Quantidade de saques excedida. Contate a central do seu cartão',
        'format error. do not try again (invalid account)' => 'Conta inválida - não tente novamente',
        'card not initialized' => 'Desbloqueie o cartão',
        'error. retry transaction' => 'Falha de comunicação - tente mais tarde',
        'format error. do not retry (authorization amount differs' => 'Valor diferente da pré autorização - não tente novamente',
        'format error. do not retry (authorization amount differs)' => 'Valor diferente da pré autorização - não tente novamente',
        'not supported. submit transaction as credit' => 'Utilize função crédito',
        'not supported. submit transaction as debit' => 'Utilize função débito',
        'not supported. submit transaction as voucher' => 'Utilize função voucher',
        'contact card issuer. do not retry' => 'Contate a central do seu cartão - não tente novamente',
        'invalid card number. do not retry' => 'Dados do cartão inválido - não tente novamente',
        'withdrawal not permited. do no retry' => 'Saque não disponível - não tente novamente',
        'withdrawal not permited. do not retry' => 'Saque não disponível - não tente novamente',
        'recurring payment not permited. do not retry' => 'Suspensão de pagamento recorrente para serviço - não tente novamente',
        'id validation failure' => 'Falha na verificação do id',
        'use the chip' => 'Utilize o chip',
        'unauthorized transaction' => 'Transação não autorizada',
        'invalid account. do not try again' => 'Conta inválida - não tente novamente',
        'invalid authorization lifecycle' => 'Ciclo de vida da autorização inválido',
        'invalid pin. try again' => 'Senha inválida. Tente novamente',
        'pin data required' => 'Senha requerida',
        'no financial impact' => 'Sem impacto financeiro',
        'fraud/security' => 'Fraude ou restrição de segurança identificada',
        'unauthorized transaction, try again' => 'Transação não autorizada, tente novamente',
        'invalid pin. do not retry' => 'Senha inválida - não tente novamente',
        'function not supported. do not retry (domestic transaction only)' => 'Função não suportada. Não tente novamente',
        'limit exceed' => 'Limite excedido',
        'invalid account' => 'Conta inválida',
    ];

    /**
     * Prefixo da mensagem da bandeira (antes dos dois-pontos).
     *
     * @var array<string, string>
     */
    private const BRAND_BY_PREFIX = [
        'provisiondataexpired' => 'Dados do cartão (PAN) desatualizados',
        'cardverificationfailed' => 'Falha na verificação do cartão',
        'cardnoteligible' => 'Cartão não elegível para tokenização no momento',
        'cardnotallowed' => 'Cartão não permitido para esta operação',
        'declined' => 'Cartão recusado para tokenização',
        'notallowed' => 'Operação não permitida para este cartão',
        'invalidparameter' => 'Parâmetro inválido',
        'failed' => 'Falha',
        'serviceerror' => 'Erro no serviço da bandeira',
        'trconfigissue' => 'Erro de configuração do token requestor',
        'unknown' => 'Ocorreu um erro',
        'invalid_pan' => 'PAN inválido',
        'tokenization_ineligible' => 'Cartão não elegível para tokenização no momento',
        'pan_ineligible' => 'PAN inelegível para tokenização',
        'issuer_declined' => 'O emissor recusou a tokenização',
        'invalid_state' => 'Estado inválido: a requisição não pode ser executada',
    ];

    /**
     * Códigos ISO 8583 / ABECS da bandeira (brand.returnCode).
     * Separado de TRANSACTION_BY_CODE porque os números colidem (ex.: e-Rede 51 ≠ bandeira 51).
     *
     * @var array<int|string, string>
     */
    private const BRAND_BY_CODE = [
        '00' => 'Sucesso',
        '1' => 'Contate a central do seu cartão',
        '2' => 'Contate a central do seu cartão',
        '3' => 'Transação não permitida - não tente novamente',
        '4' => 'Refazer a transação',
        '5' => 'Contate a central do seu cartão',
        '6' => 'Lojista, contate o adquirente',
        '7' => 'Transação não permitida para o cartão - não tente novamente',
        '12' => 'Verifique os dados do cartão',
        '13' => 'Valor da transação não permitido - não tente novamente',
        '14' => 'Verifique os dados do cartão',
        '15' => 'Dados do cartão inválido - não tente novamente',
        '19' => 'Erro no cartão – não tente novamente',
        '23' => 'Parcelamento inválido - não tente novamente',
        '30' => 'Erro no cartão – não tente novamente',
        '38' => 'Excedidas tentativas de senha. Contate a central do seu cartão',
        '39' => 'Utilize função débito',
        '41' => 'Transação não permitida - não tente novamente',
        '43' => 'Transação não permitida - não tente novamente',
        '46' => 'Transação não permitida para o cartão - não tente novamente',
        '51' => 'Não autorizada',
        '52' => 'Utilize função crédito',
        '53' => 'Utilize função crédito',
        '54' => 'Verifique os dados do cartão',
        '55' => 'Senha inválida',
        '56' => 'Verifique os dados do cartão',
        '57' => 'Transação não permitida para o cartão - não tente novamente',
        '58' => 'Transação não permitida - não tente novamente',
        '59' => 'Contate a central do seu cartão',
        '60' => 'Contate a central do seu cartão',
        '61' => 'Valor excedido. Contate a central do seu cartão',
        '62' => 'Contate a central do seu cartão',
        '63' => 'Verifique os dados do cartão',
        '64' => 'Valor da transação não permitido - não tente novamente',
        '65' => 'Quantidade de saques excedida. Contate a central do seu cartão',
        '66' => 'Transação não permitida - não tente novamente',
        '70' => 'Entrar em contato com o emissor',
        '72' => 'Conta não ativada',
        '73' => 'Saque não disponível - não tente novamente',
        '74' => 'Senha inválida - não tente novamente',
        '75' => 'Excedidas tentativas de senha. Contate a central do seu cartão',
        '76' => 'Conta destino inválida - não tente novamente',
        '77' => 'Conta origem inválida - não tente novamente',
        '78' => 'Desbloqueie o cartão',
        '79' => 'Transação não autorizada',
        '80' => 'Sem impacto financeiro',
        '81' => 'Senha inválida - não tente novamente',
        '82' => 'Erro no cartão – não tente novamente',
        '83' => 'Senha inválida - não tente novamente',
        '84' => 'Ciclo de vida da autorização inválido',
        '85' => 'Contate a central do seu cartão',
        '86' => 'Senha inválida',
        '88' => 'Senha inválida - não tente novamente',
        '89' => 'Senha inválida. Tente novamente',
        '91' => 'Falha de comunicação - tente mais tarde',
        '92' => 'Contate a central do seu cartão - não tente novamente',
        '93' => 'Transação não permitida para o cartão - não tente novamente',
        '94' => 'Contate a central do seu cartão - não tente novamente',
        '96' => 'Falha de comunicação - tente mais tarde',
        '100' => 'Contate a central do seu cartão',
        '101' => 'Verifique os dados do cartão',
        '106' => 'Excedidas tentativas de senha. Contate a central do seu cartão',
        '107' => 'Contate a central do seu cartão',
        '109' => 'Transação não permitida - não tente novamente',
        '110' => 'Valor da transação não permitido - não tente novamente',
        '111' => 'Conta inválida',
        '115' => 'Verifique os dados do cartão',
        '116' => 'Não autorizada',
        '117' => 'Senha inválida',
        '121' => 'Limite excedido',
        '122' => 'Verifique os dados do cartão',
        '130' => 'Transação não autorizada, tente novamente',
        '180' => 'Senha inválida - não tente novamente',
        '181' => 'Erro no cartão – não tente novamente',
        '190' => 'Transação não permitida - não tente novamente',
        '191' => 'Contate a central do seu cartão',
        '200' => 'Transação não permitida - não tente novamente',
        '900' => 'Contate a central do seu cartão',
        '911' => 'Falha de comunicação - tente mais tarde',
        '912' => 'Falha de comunicação - tente mais tarde',
        '1A' => 'Transação não autorizada, tente novamente',
        '5C' => 'Transação não autorizada, tente novamente',
        '6P' => 'Falha na verificação do id',
        '9G' => 'Transação não autorizada, tente novamente',
        'AB' => 'Utilize função crédito',
        'AC' => 'Utilize função débito',
        'AV' => 'Utilize função voucher',
        'B1' => 'Contate a central do seu cartão',
        'B2' => 'Contate a central do seu cartão',
        'FM' => 'Utilize o chip',
        'N0' => 'Contate a central do seu cartão',
        'N3' => 'Saque não disponível - não tente novamente',
        'N4' => 'Valor excedido. Contate a central do seu cartão',
        'N7' => 'Verifique os dados do cartão',
        'N8' => 'Valor diferente da pré autorização - não tente novamente',
        'P5' => 'Senha inválida - não tente novamente',
        'P6' => 'Senha inválida utilize a nova senha',
        'R0' => 'Suspensão de pagamento recorrente para serviço - não tente novamente',
        'R1' => 'Suspensão de pagamento recorrente para serviço - não tente novamente',
        'R2' => 'Transação não permitida para o cartão - não tente novamente',
        'R3' => 'Suspensão de pagamento recorrente para serviço - não tente novamente',
        'N01' => 'Recusado pela Rede: Emissor nunca aprovará',
        'N02' => 'Recusado pela Rede: Retentativas excessivas',
        'N03' => 'Recusado pela Rede: Atenção – verifique seus dados',
        'N04' => 'Recusado pela Rede: Subseller não é autorizado para operar',
        'N05' => 'Recusado pela Rede: Política. Estabelecimento não é autorizado para operar',
        'N06' => 'Recusado pela Rede: MCC de alto risco não é autorizado para operar',
        'N08' => 'Recusado pela Rede: Excesso de transações negadas',
        'N09' => 'A venda não foi aprovada nesta tentativa por critérios automáticos de risco de crédito',
        'N99' => 'Recusado pela Rede: Contate-nos',
    ];
}
