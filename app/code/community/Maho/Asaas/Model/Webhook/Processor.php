<?php

class Maho_Asaas_Model_Webhook_Processor
{
    public function __construct(private $client) {}

    public function process(string $eventId, string $paymentId, int $storeId): void
    {
        if ($eventId === '' || strlen($eventId) > 255 || !preg_match('/^pay_[a-zA-Z0-9_]+$/D', $paymentId)) throw new InvalidArgumentException('Invalid webhook');
        $remote = $this->client->request('GET', '/payments/' . $paymentId);
        if (($remote['id'] ?? null) !== $paymentId) throw new UnexpectedValueException('Payment mismatch');
        $subscription = null;
        if (!empty($remote['subscription'])) {
            $id = (string) $remote['subscription'];
            if (!preg_match('/^sub_[a-zA-Z0-9_]+$/D', $id)) throw new UnexpectedValueException('Invalid subscription');
            $subscription = $this->client->request('GET', '/subscriptions/' . $id);
            if (($subscription['id'] ?? null) !== $id) throw new UnexpectedValueException('Subscription mismatch');
        }
        $reference = (string) ($subscription['externalReference'] ?? $remote['externalReference'] ?? '');
        if ($reference === '' || strlen($reference) > 64) throw new UnexpectedValueException('Missing order reference');
        $this->withOrderLock($reference, function () use ($eventId, $paymentId, $storeId, $remote, $subscription, $reference) {
            $remote = $this->client->request('GET', '/payments/' . $paymentId);
            if (($remote['id'] ?? null) !== $paymentId || ($subscription === null && !empty($remote['subscription'])) || ($subscription !== null && ($remote['subscription'] ?? '') !== $subscription['id'])) throw new UnexpectedValueException('Payment mismatch');
            if ($subscription !== null) {
                $subscription = $this->client->request('GET', '/subscriptions/' . $subscription['id']);
                if (($subscription['externalReference'] ?? '') !== $reference) throw new UnexpectedValueException('Subscription mismatch');
            }
            $order = Mage::getModel('sales/order')->loadByIncrementId($reference);
            if (!$order->getId() || (int) $order->getStoreId() !== $storeId) throw new UnexpectedValueException('Order not found');
            $payment = $order->getPayment();
            if (!in_array((string) $payment->getMethod(), ['maho_asaas_pix', 'maho_asaas_boleto', 'maho_asaas_cc', 'maho_asaas_subscription'], true)) throw new UnexpectedValueException('Payment method mismatch');
            $events = $payment->getAdditionalInformation('asaas_webhook_events');
            $events = is_array($events) ? $events : [];
            if (in_array($eventId, $events, true)) return;
            $storedCustomer = (string) $payment->getAdditionalInformation('asaas_customer_id');
            if ($storedCustomer === '' || ($remote['customer'] ?? null) !== $storedCustomer) throw new UnexpectedValueException('Customer mismatch');
            $storedId = (string) $payment->getAdditionalInformation('asaas_payment_id');
            if ($subscription !== null) {
                if ($payment->getMethod() !== 'maho_asaas_subscription' || ($subscription['customer'] ?? null) !== $storedCustomer || ($subscription['id'] ?? '') !== (string) $payment->getAdditionalInformation('asaas_subscription_id')) throw new UnexpectedValueException('Subscription mismatch');
                if ($storedId !== '' && $storedId !== $paymentId) return;
                if (!(string) $payment->getAdditionalInformation('asaas_first_due_date') || ($remote['dueDate'] ?? '') !== (string) $payment->getAdditionalInformation('asaas_first_due_date')) return;
            } elseif (($remote['externalReference'] ?? '') !== $reference || $storedId === '') {
                throw new UnexpectedValueException('Payment mismatch');
            }
            $installment = (string) ($remote['installment'] ?? '');
            $expected = number_format((float) $order->getGrandTotal(), 2, '.', '');
            if ($installment !== '') {
                if ($subscription !== null || $payment->getMethod() !== 'maho_asaas_cc' || $installment !== (string) $payment->getAdditionalInformation('asaas_installment_id')) throw new UnexpectedValueException('Installment mismatch');
                $paid = $this->installmentPaid($installment, (int) $payment->getAdditionalInformation('asaas_installment_count'), $storedId, $paymentId, $storedCustomer, $reference, $expected)
                    && (new Maho_Asaas_Model_Webhook_Validation())->paid((string) ($remote['status'] ?? ''));
            } else {
                if ($subscription === null && $storedId !== $paymentId) throw new UnexpectedValueException('Payment mismatch');
                if (!isset($remote['value']) || !is_numeric($remote['value']) || number_format((float) $remote['value'], 2, '.', '') !== $expected) throw new UnexpectedValueException('Payment amount mismatch');
                $paid = (new Maho_Asaas_Model_Webhook_Validation())->paid((string) ($remote['status'] ?? ''));
                if ($storedId === '') $payment->setAdditionalInformation('asaas_payment_id', $paymentId);
            }
            $payment->setAdditionalInformation('asaas_status', (string) ($remote['status'] ?? ''));
            $events[] = $eventId;
            $payment->setAdditionalInformation('asaas_webhook_events', $events);
            if ($paid && $order->getInvoiceCollection()->getSize() === 0 && $order->canInvoice()) {
                $invoice = $order->prepareInvoice()->register()->pay();
                $invoice->setTransactionId($paymentId);
                $order->setState(Mage_Sales_Model_Order::STATE_PROCESSING, Mage_Sales_Model_Order::STATE_PROCESSING, 'Pagamento confirmado pelo Asaas.');
                Mage::getModel('core/resource_transaction')->addObject($invoice)->addObject($order)->save();
                return;
            }
            $order->save();
        });
    }

    private function installmentPaid(string $id, int $count, string $firstId, string $eventPaymentId, string $customer, string $reference, string $expected): bool
    {
        if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $id) || $count < 2 || $count > 21) throw new UnexpectedValueException('Invalid installment');
        $result = $this->client->request('GET', '/installments/' . $id . '/payments?limit=100');
        $items = $result['data'] ?? null;
        if (!is_array($items) || ($result['hasMore'] ?? null) !== false || (int) ($result['totalCount'] ?? -1) !== $count || count($items) !== $count) throw new UnexpectedValueException('Incomplete installment list');
        $ids = []; $cents = 0; $paid = true;
        $validation = new Maho_Asaas_Model_Webhook_Validation();
        foreach ($items as $item) {
            $paymentId = $item['id'] ?? '';
            if (!is_string($paymentId) || !preg_match('/^pay_[a-zA-Z0-9_]+$/D', $paymentId) || isset($ids[$paymentId]) || ($item['installment'] ?? '') !== $id || ($item['customer'] ?? '') !== $customer || ($item['externalReference'] ?? '') !== $reference || !isset($item['value']) || !is_numeric($item['value']) || (float) $item['value'] <= 0) throw new UnexpectedValueException('Invalid installment payment');
            $ids[$paymentId] = true;
            $cents += (int) round((float) $item['value'] * 100);
            $paid = $paid && $validation->paid((string) ($item['status'] ?? ''));
        }
        if (!isset($ids[$firstId], $ids[$eventPaymentId]) || $cents !== (int) round((float) $expected * 100)) throw new UnexpectedValueException('Installment total mismatch');
        return $paid;
    }

    protected function withOrderLock(string $reference, callable $callback): void
    {
        $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
        $lock = 'asaas_' . substr(hash('sha256', $reference), 0, 48);
        if ((int) $connection->fetchOne('SELECT GET_LOCK(?, 10)', [$lock]) !== 1) throw new RuntimeException('Order lock unavailable');
        try { $callback(); } finally { $connection->fetchOne('SELECT RELEASE_LOCK(?)', [$lock]); }
    }
}
