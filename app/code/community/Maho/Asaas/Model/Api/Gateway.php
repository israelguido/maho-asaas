<?php

class Maho_Asaas_Model_Api_Gateway
{
    public function __construct(private Maho_Asaas_Model_Api_Client $client) {}

    public function customer(array $data): array { return $this->client->request('POST', '/customers', $data); }
    public function payment(array $data): array { return $this->client->request('POST', '/payments', $data); }
    public function subscription(array $data): array { return $this->client->request('POST', '/subscriptions', $data); }
    public function getPayment(string $id): array { return $this->client->request('GET', '/payments/' . $this->id($id)); }
    public function pix(string $id): array { return $this->client->request('GET', '/payments/' . $this->id($id) . '/pixQrCode'); }
    public function boleto(string $id): array { return $this->client->request('GET', '/payments/' . $this->id($id) . '/identificationField'); }

    private function id(string $id): string
    {
        if (!preg_match('/^pay_[a-zA-Z0-9_]+$/D', $id)) throw new InvalidArgumentException('Invalid payment ID');
        return $id;
    }
}
