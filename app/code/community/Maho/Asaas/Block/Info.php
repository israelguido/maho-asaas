<?php
class Maho_Asaas_Block_Info extends Mage_Payment_Block_Info
{
    protected function _construct()
    {
        parent::_construct();
        $this->setTemplate('maho/asaas/info.phtml');
    }

    public function value(string $key): string
    {
        $value = $this->getInfo()->getAdditionalInformation($key);
        return is_scalar($value) ? (string) $value : '';
    }

    public function qrImage(): string
    {
        $image = $this->value('asaas_pix_image');
        if (strlen($image) > 1048576 || !preg_match('/^[A-Za-z0-9+\/=]+$/D', $image)) return '';
        $decoded = base64_decode($image, true);
        if ($decoded === false || !str_starts_with($decoded, "\x89PNG\r\n\x1a\n")) return '';
        return 'data:image/png;base64,' . $image;
    }

    public function boletoUrl(): string
    {
        return $this->safeBoletoUrl($this->value('asaas_boleto_url'));
    }

    private function safeBoletoUrl(string $url): string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])) return '';
        $host = strtolower($parts['host'] ?? '');
        return ($host === 'asaas.com' || str_ends_with($host, '.asaas.com')) ? $url : '';
    }
    public function invoiceUrl(): string
    {
        return $this->safeBoletoUrl($this->value('asaas_invoice_url'));
    }

    public function firstSubscriptionBoleto(): array
    {
        $subscription = $this->value('asaas_subscription_id');
        $due = $this->value('asaas_first_due_date');
        $customer = $this->value('asaas_customer_id');
        if (!preg_match('/^sub_[a-zA-Z0-9_]+$/D', $subscription) || !$due || !$customer) return [];
        try {
            $order = $this->getInfo()->getOrder();
            if (!$order || $order->getPayment()->getMethod() !== 'maho_asaas_subscription') return [];
            $api = Mage::helper('maho_asaas')->apiClient($order->getStoreId());
            $list = $api->request('GET', '/subscriptions/' . $subscription . '/payments?limit=100');
            $matching = array_values(array_filter($list['data'] ?? [], fn($charge) =>
                ($charge['subscription'] ?? '') === $subscription && ($charge['customer'] ?? '') === $customer &&
                ($charge['billingType'] ?? '') === 'BOLETO' && ($charge['dueDate'] ?? '') === $due &&
                number_format((float) ($charge['value'] ?? 0), 2, '.', '') === number_format((float) $order->getGrandTotal(), 2, '.', '')
            ));
            if (count($matching) !== 1 || !preg_match('/^pay_[a-zA-Z0-9_]+$/D', (string) ($matching[0]['id'] ?? ''))) return [];
            $line = $api->request('GET', '/payments/' . $matching[0]['id'] . '/identificationField');
            return ['line' => (string) ($line['identificationField'] ?? ''), 'url' => $this->safeBoletoUrl((string) ($matching[0]['bankSlipUrl'] ?? ''))];
        } catch (Throwable $e) {
            return [];
        }
    }

}
