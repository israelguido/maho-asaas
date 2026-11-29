<?php

class Maho_Asaas_Model_Method_Subscription extends Maho_Asaas_Model_Method_Abstract
{
    protected $_code = 'maho_asaas_subscription';
    protected $_formBlockType = 'maho_asaas/form_subscription';

    public function assignData($data)
    {
        parent::assignData($data);
        $data = $data instanceof Maho\DataObject ? $data : new Maho\DataObject($data);
        foreach (['asaas_subscription_consent', 'asaas_subscription_amount', 'asaas_subscription_cycle', 'asaas_subscription_date'] as $field) {
            $this->getInfoInstance()->setAdditionalInformation($field, (string) $data->getData($field));
        }
        return $this;
    }

    public function validate()
    {
        parent::validate();
        $quote = Mage::getSingleton('checkout/session')->getQuote();
        $this->validateTerms($quote, $this->getInfoInstance());
        return $this;
    }

    public function initialize($paymentAction, $stateObject)
    {
        $payment = $this->getInfoInstance();
        $order = $payment->getOrder();
        $this->validateTerms($order, $payment);
        $stateObject->setState(Mage_Sales_Model_Order::STATE_PENDING_PAYMENT)->setStatus('pending_payment')->setIsNotified(false);
        return $this;
    }

    private function validateTerms($order, $payment): void
    {
        $currency = (string) ($order instanceof Mage_Sales_Model_Quote ? $order->getQuoteCurrencyCode() : $order->getOrderCurrencyCode());
        $amount = number_format((float) $order->getGrandTotal(), 2, '.', '');
        $cycle = (string) Mage::getStoreConfig('payment/maho_asaas_subscription/cycle', $order->getStoreId());
        $date = Mage::app()->getLocale()->utcToStore()->format('Y-m-d');
        $terms = new Maho_Asaas_Model_Subscription_Terms();
        if ($currency !== 'BRL' || !$terms->accepted(
            (string) $payment->getAdditionalInformation('asaas_subscription_consent'),
            (string) $payment->getAdditionalInformation('asaas_subscription_amount'), $amount,
            (string) $payment->getAdditionalInformation('asaas_subscription_cycle'), $cycle,
            (string) $payment->getAdditionalInformation('asaas_subscription_date'), $date,
        )) Mage::throwException('Confirme novamente o valor, a periodicidade e a data da assinatura.');
    }

    public function createAfterOrder($order): void
    {
        $this->withOrderLock($order, function () use ($order) {
            $order = Mage::getModel('sales/order')->load($order->getId());
            $payment = $order->getPayment();
            if (!$order->getId() || !$payment || $payment->getMethod() !== $this->_code || $payment->getAdditionalInformation('asaas_subscription_state') || $payment->getAdditionalInformation('asaas_subscription_id')) return;
            $customer = $this->customer($order);
            $due = (string) $payment->getAdditionalInformation('asaas_subscription_date');
            $payload = (new Maho_Asaas_Model_Subscription_Terms())->payload(
                $customer, (string) $order->getIncrementId(),
                (string) $payment->getAdditionalInformation('asaas_subscription_amount'),
                (string) $payment->getAdditionalInformation('asaas_subscription_cycle'), $due,
            );
            (new Maho_Asaas_Model_Subscription_Submitter())->submit($payment, $customer, $due, fn() => $this->api($order)->request('POST', '/subscriptions', $payload));
        });
    }
}
