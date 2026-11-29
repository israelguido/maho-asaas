<?php
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Api/Client.php';
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Api/Gateway.php';
$calls = [];
$client = new Maho_Asaas_Model_Api_Client('test', true, function ($method, $url, $headers, $body) use (&$calls) {
    $calls[] = [$method, parse_url($url, PHP_URL_PATH), $body === null ? null : json_decode($body, true)];
    return [200, '{"id":"ok"}'];
});
$gateway = new Maho_Asaas_Model_Api_Gateway($client);
$gateway->customer(['name' => 'Test', 'cpfCnpj' => '12345678909']);
$gateway->payment(['customer' => 'cus_123', 'billingType' => 'PIX', 'value' => 10, 'dueDate' => '2026-12-01']);
$gateway->pix('pay_123');
$gateway->boleto('pay_123');
$gateway->subscription(['customer' => 'cus_123', 'billingType' => 'BOLETO', 'cycle' => 'MONTHLY', 'value' => 10, 'nextDueDate' => '2026-12-01']);
$expected = [['POST','/v3/customers'], ['POST','/v3/payments'], ['GET','/v3/payments/pay_123/pixQrCode'], ['GET','/v3/payments/pay_123/identificationField'], ['POST','/v3/subscriptions']];
foreach ($expected as $i => $request) if (array_slice($calls[$i], 0, 2) !== $request) throw new RuntimeException('Incorrect request ' . $i);
try { $gateway->pix('../customers'); throw new RuntimeException('Invalid ID accepted'); } catch (InvalidArgumentException $e) {}
echo "RequestsTest: OK\n";
