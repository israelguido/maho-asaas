<?php

class Maho_Asaas_Model_Subscription_Submitter
{
    public function submit($payment, string $customerId, string $firstDueDate, callable $create): bool
    {
        if ($payment->getAdditionalInformation('asaas_subscription_state') || $payment->getAdditionalInformation('asaas_subscription_id')) return false;
        $payment->setAdditionalInformation('asaas_customer_id', $customerId);
        $payment->setAdditionalInformation('asaas_first_due_date', $firstDueDate);
        $payment->setAdditionalInformation('asaas_subscription_state', 'creating');
        $payment->save();
        $response = $create();
        $id = (string) ($response['id'] ?? '');
        if (!preg_match('/^sub_[a-zA-Z0-9_]+$/D', $id)) throw new UnexpectedValueException('Invalid Asaas subscription ID');
        $payment->setAdditionalInformation('asaas_subscription_id', $id);
        $payment->setAdditionalInformation('asaas_subscription_state', 'created');
        $payment->save();
        return true;
    }
}
