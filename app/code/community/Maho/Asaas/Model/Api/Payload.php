<?php

class Maho_Asaas_Model_Api_Payload
{
    public function payment(string $customer, string $type, string $amount, string $dueDate, string $reference, int $installments = 1, string $cardToken = ''): array
    {
        if (!preg_match('/^cus_[a-zA-Z0-9_]+$/D', $customer) || !in_array($type, ['PIX', 'BOLETO', 'CREDIT_CARD'], true) || !preg_match('/^\d+\.\d{2}$/D', $amount) || (float) $amount <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $dueDate) || $reference === '' || $installments < 1 || ($type !== 'CREDIT_CARD' && $installments !== 1) || ($type === 'CREDIT_CARD' && $cardToken === '')) {
            throw new InvalidArgumentException('Invalid Asaas payment data');
        }
        $payload = ['customer' => $customer, 'billingType' => $type, 'dueDate' => $dueDate, 'externalReference' => $reference];
        if ($installments > 1) {
            $payload['installmentCount'] = $installments;
            $payload['totalValue'] = $amount;
        } else {
            $payload['value'] = $amount;
        }
        if ($type === 'CREDIT_CARD') $payload['creditCardToken'] = $cardToken;
        return $payload;
    }
}
