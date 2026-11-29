<?php
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Api/Client.php';
$calls = [];
$transport = function ($method, $url, $headers, $body) use (&$calls) {
    $calls[] = compact('method', 'url', 'headers', 'body');
    return [200, '{"id":"pay_123"}'];
};
$client = new Maho_Asaas_Model_Api_Client('secret', true, $transport);
$result = $client->request('POST', '/payments', ['value' => 10]);
if ($result['id'] !== 'pay_123' || $calls[0]['url'] !== 'https://api-sandbox.asaas.com/v3/payments' || !in_array('access_token: secret', $calls[0]['headers'], true) || json_decode($calls[0]['body'], true)['value'] !== 10) throw new RuntimeException('Invalid API request');
try {
    (new Maho_Asaas_Model_Api_Client('secret', false, fn() => [401, '{"errors":[{"description":"secret"}]}']))->request('GET', '/payments');
    throw new RuntimeException('Expected failure');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Asaas API request failed (HTTP 401)') throw $e;
}
try {
    (new Maho_Asaas_Model_Api_Client("secret\r\nInjected: yes", true, $transport))->request('GET', '/payments');
    throw new RuntimeException('Header injection accepted');
} catch (InvalidArgumentException $e) {}
echo "ClientTest: OK\n";
