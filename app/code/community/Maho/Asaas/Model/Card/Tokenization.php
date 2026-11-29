<?php

class Maho_Asaas_Model_Card_Tokenization
{
    public function tokenize($api, array $buyer, array $card, string $ip): array
    {
        $document = preg_replace('/\D/', '', (string) ($buyer['cpfCnpj'] ?? ''));
        $number = preg_replace('/\D/', '', (string) ($card['number'] ?? ''));
        $month = (string) ($card['expiryMonth'] ?? '');
        $year = (string) ($card['expiryYear'] ?? '');
        if (preg_match('/^\d{2}$/D', $year)) $year = '20' . $year;
        $ccv = (string) ($card['ccv'] ?? '');
        $holder = trim((string) ($card['holderName'] ?? ''));
        $reference = (string) ($buyer['reference'] ?? '');
        if (!Maho_Asaas_Model_Document::valid($document) || !filter_var($ip, FILTER_VALIDATE_IP)
            || !preg_match('/^\d{13,19}$/D', $number) || !preg_match('/^\d{3,4}$/D', $ccv)
            || !preg_match('/^(0[1-9]|1[0-2])$/D', $month) || !preg_match('/^20\d{2}$/D', $year)
            || $holder === '' || strlen($holder) > 100 || !preg_match('/^[a-zA-Z0-9_-]{1,100}$/D', $reference)
            || !filter_var($buyer['email'] ?? '', FILTER_VALIDATE_EMAIL) || trim((string) ($buyer['name'] ?? '')) === ''
            || preg_match('/^\d{8}$/D', (string) ($buyer['postalCode'] ?? '')) !== 1
            || trim((string) ($buyer['addressNumber'] ?? '')) === '' || trim((string) ($buyer['phone'] ?? '')) === '') {
            throw new InvalidArgumentException('Invalid card or billing information');
        }
        $result = $api->request('GET', '/customers?externalReference=' . rawurlencode($reference) . '&limit=2');
        $existing = $result['data'] ?? [];
        if (!is_array($existing) || ($result['totalCount'] ?? 0) > 1 || count($existing) > 1) throw new UnexpectedValueException('Ambiguous customer');
        if ($existing) {
            $customer = $existing[0];
            if (preg_replace('/\D/', '', (string) ($customer['cpfCnpj'] ?? '')) !== $document) throw new UnexpectedValueException('Customer document mismatch');
        } else {
            $customer = $api->request('POST', '/customers', [
                'name' => $buyer['name'], 'cpfCnpj' => $document, 'email' => $buyer['email'],
                'phone' => $buyer['phone'], 'postalCode' => $buyer['postalCode'],
                'address' => $buyer['address'], 'addressNumber' => $buyer['addressNumber'],
                'province' => $buyer['province'], 'externalReference' => $reference,
            ]);
        }
        $customerId = (string) ($customer['id'] ?? '');
        if (!preg_match('/^cus_[a-zA-Z0-9_]+$/D', $customerId)) throw new UnexpectedValueException('Invalid customer ID');
        $response = $api->request('POST', '/creditCard/tokenizeCreditCard', [
            'customer' => $customerId,
            'creditCard' => ['holderName' => $holder, 'number' => $number, 'expiryMonth' => $month, 'expiryYear' => $year, 'ccv' => $ccv],
            'creditCardHolderInfo' => ['name' => $holder, 'email' => $buyer['email'], 'cpfCnpj' => $document, 'postalCode' => $buyer['postalCode'], 'addressNumber' => $buyer['addressNumber'], 'phone' => $buyer['phone']],
            'remoteIp' => $ip,
        ]);
        $token = (string) ($response['creditCardToken'] ?? '');
        if ($token === '' || strlen($token) > 512 || preg_match('/[\r\n]/', $token)) throw new UnexpectedValueException('Invalid card token');
        return ['customer' => $customerId, 'token' => $token];
    }
}
