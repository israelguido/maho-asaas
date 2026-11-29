<?php

class Maho_Asaas_Model_Api_Client
{
    public function __construct(private string $token, private bool $sandbox, private $transport = null) {}

    public function request(string $method, string $path, ?array $data = null): array
    {
        if (($this->token === '' || preg_match('/[\r\n]/', $this->token)) || !preg_match('~^/[a-zA-Z0-9_/?=&.%-]+$~D', $path)) {
            throw new InvalidArgumentException('Invalid Asaas API configuration or path');
        }
        $url = ($this->sandbox ? 'https://api-sandbox.asaas.com/v3' : 'https://api.asaas.com/v3') . $path;
        $headers = ['accept: application/json', 'content-type: application/json', 'User-Agent: Maho-Asaas/1.0', 'access_token: ' . $this->token];
        $body = $data === null ? null : json_encode($data, JSON_THROW_ON_ERROR);
        if ($this->transport) {
            [$status, $response] = ($this->transport)($method, $url, $headers, $body);
        } else {
            $curl = curl_init($url);
            curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 30, CURLOPT_POSTFIELDS => $body]);
            $response = curl_exec($curl);
            $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            curl_close($curl);
            if ($response === false) throw new RuntimeException('Asaas API connection failed');
        }
        if ($status < 200 || $status >= 300) throw new RuntimeException('Asaas API request failed (HTTP ' . (int) $status . ')');
        $decoded = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) throw new RuntimeException('Invalid Asaas API response');
        return $decoded;
    }
}
