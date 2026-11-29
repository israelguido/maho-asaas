<?php

class Maho_Asaas_Model_Webhook_Validation
{
    public function authenticated(string $expected, string $received): bool
    {
        return $expected !== '' && $received !== '' && hash_equals($expected, $received);
    }

    public function matches(array $payment, string $id, string $reference, string $amount): bool
    {
        if ($id === '' || $reference === '' || !isset($payment['value']) || !is_numeric($payment['value']) || !preg_match('/^\d+\.\d{2}$/D', $amount)) return false;
        return ($payment['id'] ?? null) === $id
            && ($payment['externalReference'] ?? null) === $reference
            && number_format((float) $payment['value'], 2, '.', '') === $amount;
    }

    public function paid(string $status): bool
    {
        return in_array($status, ['CONFIRMED', 'RECEIVED'], true);
    }
}
