<?php
class Maho_Asaas_Model_Observer_Payment
{
    public function process(\Maho\Event\Observer $observer): void
    {
        $order = $observer->getEvent()->getOrder();
        $method = $order->getPayment()->getMethodInstance();
        if (!$method instanceof Maho_Asaas_Model_Method_Transfer && !$method instanceof Maho_Asaas_Model_Method_Cc) return;
        try { $method->createPayment($order); }
        catch (Throwable $e) { Mage::log('Asaas payment observer failed: ' . get_class($e), Mage::LOG_ERROR, 'asaas.log'); }
    }
}
