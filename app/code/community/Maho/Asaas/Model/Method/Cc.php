<?php
class Maho_Asaas_Model_Method_Cc extends Maho_Asaas_Model_Method_Abstract
{
    protected $_code = 'maho_asaas_cc';
    protected $_formBlockType = 'maho_asaas/form_cc';

    public function assignData($data)
    {
        $data = $data instanceof Maho\DataObject ? $data : new Maho\DataObject($data);
        $payment = $this->getInfoInstance();
        $nonce = (string) $data->getData('asaas_card_confirmation');
        $expected = (string) $payment->getAdditionalInformation('asaas_card_confirmation_hash');
        $count = (int) $payment->getAdditionalInformation('asaas_installment_count');
        $max = (int) $this->getConfigData('max_installments');
        if (!$nonce || !$expected || !hash_equals($expected, hash('sha256', $nonce)) || $count < 1 || $count > min(12, max(1, $max))) Mage::throwException('Valide novamente os dados do cartão.');
        return $this;
    }

    public function validate()
    {
        parent::validate();
        $payment = $this->getInfoInstance();
        if (!$payment->getAdditionalInformation('asaas_customer_id') || !$payment->getAdditionalInformation('asaas_card_token_enc')) Mage::throwException('Não foi possível validar o cartão. Tente novamente.');
        return $this;
    }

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
                $encrypted = (string) $payment->getAdditionalInformation('asaas_card_token_enc');
                $token = Mage::helper('core')->decrypt($encrypted);
                $customer = (string) $payment->getAdditionalInformation('asaas_customer_id');
                $ip = (string) $payment->getAdditionalInformation('asaas_remote_ip');
                $installments = (int) $payment->getAdditionalInformation('asaas_installment_count');
                if (!$token || !preg_match('/^cus_[a-zA-Z0-9_]+$/D', $customer) || !filter_var($ip, FILTER_VALIDATE_IP) || $installments < 1 || $installments > 12 || (float) $order->getGrandTotal() <= 0) throw new RuntimeException('Invalid card payment data');
                $quote = Mage::getModel('sales/quote')->load($order->getQuoteId());
                $quotePayment = $quote->getId() ? $quote->getPayment() : null;
                $confirmation = (string) $payment->getAdditionalInformation('asaas_card_confirmation_hash');
                if (!$quotePayment || !$confirmation || !hash_equals($confirmation, (string) $quotePayment->getAdditionalInformation('asaas_card_confirmation_hash')) || !hash_equals($encrypted, (string) $quotePayment->getAdditionalInformation('asaas_card_token_enc')) || $customer !== (string) $quotePayment->getAdditionalInformation('asaas_customer_id')) throw new RuntimeException('Card token already consumed or replaced');
                $quotePayment->setAdditionalInformation('asaas_card_consumed_hash', hash('sha256', $confirmation))->unsAdditionalInformation('asaas_card_token_enc')->unsAdditionalInformation('asaas_card_confirmation_hash')->save();
                $payment->unsAdditionalInformation('asaas_card_token_enc')->unsAdditionalInformation('asaas_card_confirmation_hash')->save();
                $reference = (string) $order->getIncrementId();
                $api = $this->api($order);
                $payer = $api->request('GET', '/customers/' . $customer);
                $document = preg_replace('/\D/', '', (string) $payment->getAdditionalInformation('asaas_doc_number'));
                if (($payer['id'] ?? '') !== $customer || preg_replace('/\D/', '', (string) ($payer['cpfCnpj'] ?? '')) !== $document || !Maho_Asaas_Model_Document::valid($document)) throw new RuntimeException('Asaas customer mismatch');
                $result = $api->request('GET', '/payments?externalReference=' . rawurlencode($reference) . '&limit=2');
                if (($result['totalCount'] ?? 0) || count($result['data'] ?? [])) throw new RuntimeException('Existing payment requires review');
                $payload = ['customer' => $customer, 'billingType' => 'CREDIT_CARD', 'dueDate' => Mage::app()->getLocale()->utcToStore()->format('Y-m-d'), 'externalReference' => $reference, 'description' => 'Pedido ' . $reference, 'creditCardToken' => $token, 'remoteIp' => $ip];
                if ($installments > 1) { $payload['installmentCount'] = $installments; $payload['totalValue'] = (float) $order->getGrandTotal(); }
                else { $payload['value'] = (float) $order->getGrandTotal(); }
                $charge = $api->request('POST', '/payments', $payload);
                unset($token, $payload);
                $id = (string) ($charge['id'] ?? '');
                if (!preg_match('/^pay_[a-zA-Z0-9_]+$/D', $id)) throw new RuntimeException('Invalid payment ID');
                $payment->setAdditionalInformation('asaas_payment_id', $id);
                $payment->setAdditionalInformation('asaas_status', (string) ($charge['status'] ?? ''));
                if ($installments > 1) {
                    $installmentId = (string) ($charge['installment'] ?? '');
                    if (!preg_match('/^[a-fA-F0-9]{8}-[a-fA-F0-9]{4}-[a-fA-F0-9]{4}-[a-fA-F0-9]{4}-[a-fA-F0-9]{12}$/D', $installmentId)) throw new RuntimeException('Invalid installment ID');
                    $payment->setAdditionalInformation('asaas_installment_id', $installmentId);
                }
                $payment->setAdditionalInformation('asaas_attempt', 'ready')->save();
            } catch (Throwable $e) {
                $payment->unsAdditionalInformation('asaas_card_token_enc')->unsAdditionalInformation('asaas_card_confirmation_hash')->setAdditionalInformation('asaas_attempt', 'needs_review')->save();
                $order->addStatusHistoryComment('Asaas: a cobrança precisa de conferência manual antes de outra tentativa.')->save();
                Mage::log('Asaas card payment needs review: ' . get_class($e), Mage::LOG_ERROR, 'asaas.log');
            }
        });
    }

}
