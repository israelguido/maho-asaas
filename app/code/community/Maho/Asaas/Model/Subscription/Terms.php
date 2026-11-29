<?php

class Maho_Asaas_Model_Subscription_Terms
{
    public function payload(string $customer, string $reference, string $amount, string $cycle, string $firstDueDate): array
    {
        if (!preg_match('/^cus_[a-zA-Z0-9_]+$/D', $customer) || $reference === '' || !preg_match('/^\d+\.\d{2}$/D', $amount) || (float) $amount <= 0 || !$this->validCycle($cycle) || !$this->validDate($firstDueDate)) {
            throw new InvalidArgumentException('Invalid subscription terms');
        }
        return [
            'customer' => $customer,
            'billingType' => 'BOLETO',
            'value' => (float) $amount,
            'cycle' => $cycle,
            'nextDueDate' => $firstDueDate,
            'externalReference' => $reference,
            'description' => 'Assinatura do pedido ' . $reference,
        ];
    }

    public function accepted(string $consent, string $shownAmount, string $amount, string $shownCycle, string $cycle, string $shownDate, string $firstDueDate): bool
    {
        return $consent === '1' && preg_match('/^\d+\.\d{2}$/D', $amount) === 1 && (float) $amount > 0
            && $shownAmount === $amount && $shownCycle === $cycle && $this->validCycle($cycle)
            && $shownDate === $firstDueDate && $this->validDate($firstDueDate);
    }

    private function validCycle(string $cycle): bool
    {
        return in_array($cycle, ['WEEKLY', 'BIWEEKLY', 'MONTHLY', 'BIMONTHLY', 'QUARTERLY', 'SEMIANNUALLY', 'YEARLY'], true);
    }

    private function validDate(string $date): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $matches)) return false;
        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]);
    }
}
