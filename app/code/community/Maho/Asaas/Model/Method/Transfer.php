<?php

abstract class Maho_Asaas_Model_Method_Transfer extends Maho_Asaas_Model_Method_Abstract
{
    abstract protected function billingType(): string;

    public function initialize($paymentAction, $stateObject)
    {
        if ($this->getInfoInstance()->getOrder()->getOrderCurrencyCode() !== 'BRL') Mage::throwException('O Asaas aceita pagamentos somente em reais.');
        $stateObject->setState(Mage_Sales_Model_Order::STATE_PENDING_PAYMENT)->setStatus('pending_payment')->setIsNotified(false);
        return $this;
    }

    public function createPayment($order): void
    {
        $this->withOrderLock($order, function () use ($order) {
            $order = Mage::getModel('sales/order')->load($order->getId());
            $payment = $order->getPayment();
            if ($order->getOrderCurrencyCode() !== 'BRL') throw new RuntimeException('Invalid order currency');
            if ($payment->getAdditionalInformation('asaas_attempt')) return;
            $payment->setAdditionalInformation('asaas_attempt', 'creating')->save();
            try {
                $api = $this->api($order);
                $reference = (string) $order->getIncrementId();
                $customerId = $this->customer($order);
                $result = $api->request('GET', '/payments?externalReference=' . rawurlencode($reference) . '&limit=2');
                $entries = $result['data'] ?? [];
                if (($result['totalCount'] ?? 0) > 1 || count($entries) > 1) throw new RuntimeException('Ambiguous Asaas payments');
                $amount = number_format((float) $order->getGrandTotal(), 2, '.', '');
                $charge = $entries[0] ?? null;
                if ($charge) {
                    if (($charge['externalReference'] ?? '') !== $reference || ($charge['customer'] ?? '') !== $customerId || ($charge['billingType'] ?? '') !== $this->billingType() || number_format((float) ($charge['value'] ?? 0), 2, '.', '') !== $amount || !in_array($charge['status'] ?? '', ['PENDING', 'RECEIVED', 'CONFIRMED'], true)) throw new RuntimeException('Existing Asaas payment mismatch');
                } else {
                    $charge = $api->request('POST', '/payments', ['customer' => $customerId, 'billingType' => $this->billingType(), 'value' => (float) $amount, 'dueDate' => Mage::app()->getLocale()->utcToStore($order->getStoreId())->modify('+3 days')->format('Y-m-d'), 'externalReference' => $reference, 'description' => 'Pedido ' . $reference]);
                }
                $id = (string) ($charge['id'] ?? '');
                if (!preg_match('/^pay_[a-zA-Z0-9_]+$/D', $id)) throw new UnexpectedValueException('Invalid Asaas payment ID');
                $payment->setAdditionalInformation('asaas_payment_id', $id);
                $payment->setAdditionalInformation('asaas_customer_id', $customerId);
                $payment->setAdditionalInformation('asaas_status', (string) ($charge['status'] ?? ''));
                $payment->setAdditionalInformation('asaas_invoice_url', (string) ($charge['invoiceUrl'] ?? ''));
                $payment->save();
                if ($this->billingType() === 'PIX') {
                    // O Pix pode ser pago pela fatura mesmo enquanto o QR é preparado.
                    if (empty($charge['invoiceUrl'])) throw new RuntimeException('Missing payment link');
                } else {
                    $data = $api->request('GET', '/payments/' . $id . '/identificationField');
                    $payment->setAdditionalInformation('asaas_boleto_line', (string) ($data['identificationField'] ?? ''));
                    $payment->setAdditionalInformation('asaas_boleto_url', (string) ($charge['bankSlipUrl'] ?? ''));
                }
                $payment->setAdditionalInformation('asaas_attempt', 'ready')->save();
            } catch (Throwable $e) {
                $payment->setAdditionalInformation('asaas_attempt', 'needs_review')->save();
                $order->addStatusHistoryComment('Asaas: a cobrança precisa de conferência manual antes de outra tentativa.')->save();
                Mage::log('Asaas payment needs review: ' . get_class($e), Mage::LOG_ERROR, 'asaas.log');
            }
        });
    }
}
