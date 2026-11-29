<?php
// Opt-in: creates and removes test records in the Asaas sandbox only.
if (getenv('ASAAS_RUN_SANDBOX_TESTS') !== '1') { echo "Sandbox smoke test skipped\n"; exit(0); }
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Api/Client.php';
$transport = static function ($method, $url, $headers, $body) {
    $curl = curl_init($url);
    curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 30, CURLOPT_POSTFIELDS => $body]);
    $result = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if ($result === false) echo 'cURL error code: ' . curl_errno($curl) . "\n";
    curl_close($curl);
    if ($status >= 400) {
        $data = json_decode((string) $result, true);
        foreach (($data['errors'] ?? []) as $error) {
            $code = (string) ($error['code'] ?? 'unknown');
            echo 'API error code: ' . (preg_match('/^[a-zA-Z0-9_.-]+$/D', $code) ? $code : 'unknown') . "\n"; if (isset($error['description']) && is_string($error['description']) && !str_contains($error['description'], (string) getenv('ASAAS_SANDBOX_API_KEY'))) echo 'API reason: ' . $error['description'] . "\n";
        }
    }
    return [$status, (string) $result];
};
$api = new Maho_Asaas_Model_Api_Client((string) getenv('ASAAS_SANDBOX_API_KEY'), true, $transport);
$created = [];
$customerId = '';
try {
    $stage = 'customer';
    $customer = $api->request('POST', '/customers', ['name' => 'Teste Integracao Maho', 'cpfCnpj' => '24971563792', 'notificationDisabled' => true, 'externalReference' => 'maho-test-' . bin2hex(random_bytes(8))]);
    $customerId = (string) ($customer['id'] ?? '');
    if (!preg_match('/^cus_[a-zA-Z0-9_]+$/D', $customerId)) throw new RuntimeException('Customer creation failed');
    foreach (['PIX', 'BOLETO'] as $type) {
        if (getenv('ASAAS_TEST_METHOD') && getenv('ASAAS_TEST_METHOD') !== $type) continue;
        $stage = $type . ' payment';
        $payment = $api->request('POST', '/payments', ['customer' => $customerId, 'billingType' => $type, 'value' => 10, 'dueDate' => date('Y-m-d', strtotime('+3 days')), 'externalReference' => 'maho-test-' . bin2hex(random_bytes(8))]);
        $id = (string) ($payment['id'] ?? '');
        if (!preg_match('/^pay_[a-zA-Z0-9_]+$/D', $id)) throw new RuntimeException('Payment creation failed');
        $created[] = $id;
        $endpoint = $type === 'PIX' ? 'pixQrCode' : 'identificationField';
        $stage = $type . ' data';
        $result = $api->request('GET', '/payments/' . $id . '/' . $endpoint);
        if (empty($result[$type === 'PIX' ? 'payload' : 'identificationField'])) throw new RuntimeException($type . ' data missing');
        echo $type . ": sandbox OK\n";
    }
} catch (Throwable $e) {
    echo 'Sandbox smoke test failed at ' . $stage . ': ' . get_class($e) . (preg_match('/HTTP [0-9]+/', $e->getMessage(), $match) ? ' ' . $match[0] : (in_array($e->getMessage(), ['Customer creation failed', 'Payment creation failed', 'PIX data missing', 'BOLETO data missing'], true) ? ' ' . $e->getMessage() : '')) . "\n";
    $failed = true;
} finally {
    foreach ($created as $id) {
        try { $api->request('DELETE', '/payments/' . $id); } catch (Throwable $e) { fwrite(STDERR, "Could not delete a sandbox payment\n"); $failed = true; }
    }
    if ($customerId !== '') {
        try { $api->request('DELETE', '/customers/' . $customerId); } catch (Throwable $e) { fwrite(STDERR, "Could not delete sandbox customer\n"); $failed = true; }
    }
}
exit(!empty($failed) ? 1 : 0);
