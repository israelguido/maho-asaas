<?php
class Mage_Payment_Model_Method_Abstract {}
class FakePayment {
    public array $data = [];
    public function getAdditionalInformation($key) { return $this->data[$key] ?? null; }
    public function setAdditionalInformation($key, $value) { $this->data[$key] = $value; return $this; }
    public function unsAdditionalInformation($key) { unset($this->data[$key]); return $this; }
    public function save() { return $this; }
}
class FakeOrder {
    public function __construct(public FakePayment $payment) {}
    public function load($id) { return $this; }
    public function getId() { return 7; }
    public function getQuoteId() { return 8; }
    public function getStoreId() { return 1; }
    public function getRemoteIp() { return '8.8.8.8'; }
    public function getPayment() { return $this->payment; }
    public function getIncrementId() { return '100001'; }
    public function getGrandTotal() { return 25; }
    public function getOrderCurrencyCode() { return 'BRL'; }
    public function addStatusHistoryComment($s) { return $this; }
    public function save() { return $this; }
}
class Mage {
    public const LOG_ERROR = 3;
    public static function app() { return new class { public function getLocale() { return new class { public function utcToStore($store = null) { return new DateTimeImmutable('2026-12-01', new DateTimeZone('UTC')); } }; } }; }
    public static FakeOrder $order;
    public static $quote;
    public static function getModel($name) { if ($name === 'core/date') return new class { public function date($f, $t = null) { return '2026-12-01'; } }; if ($name === 'sales/quote') return self::$quote; return self::$order; }
    public static function helper($name) { return new class { public function decrypt($s) { return $s; } }; }
    public static function log(...$args) {}
}
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Api/Client.php';
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Method/Abstract.php';
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Method/Transfer.php';
class TestTransfer extends Maho_Asaas_Model_Method_Transfer {
    public function __construct(public Maho_Asaas_Model_Api_Client $client) {}
    protected function api($order): Maho_Asaas_Model_Api_Client { return $this->client; }
    protected function billingType(): string { return 'PIX'; }
    protected function customer($order): string { return 'cus_123'; }
    protected function withOrderLock($order, callable $callback) { return $callback(); }
}
$requests = [];
$client = new Maho_Asaas_Model_Api_Client('test', true, function ($method, $url, $headers, $body) use (&$requests) {
    $requests[] = [$method, parse_url($url, PHP_URL_PATH)];
    if ($method === 'POST') throw new RuntimeException('Ambiguous timeout');
    return [200, '{"totalCount":0,"data":[]}'];
});
Mage::$order = new FakeOrder(new FakePayment());
$method = new TestTransfer($client);
$method->createPayment(Mage::$order);
$method->createPayment(Mage::$order);
if (Mage::$order->payment->data['asaas_attempt'] !== 'needs_review' || count(array_filter($requests, fn($r) => $r[0] === 'POST')) !== 1) throw new RuntimeException('Ambiguous attempt retried');
$client = new Maho_Asaas_Model_Api_Client('test', true, function ($method, $url, $headers, $body) {
    if ($method === 'POST') return [200, '{"id":"pay_123","status":"PENDING","invoiceUrl":"https://sandbox.asaas.com/i/test"}'];
    if (str_ends_with($url, '/pixQrCode')) return [200, '{"payload":"pix-code","encodedImage":"image"}'];
    return [200, '{"totalCount":0,"data":[]}'];
});
Mage::$order = new FakeOrder(new FakePayment());
(new TestTransfer($client))->createPayment(Mage::$order);
$stored = Mage::$order->payment->data;
if ($stored['asaas_attempt'] !== 'ready' || $stored['asaas_payment_id'] !== 'pay_123' || $stored['asaas_customer_id'] !== 'cus_123' || $stored['asaas_invoice_url'] !== 'https://sandbox.asaas.com/i/test') throw new RuntimeException('Successful charge not persisted');
echo "TransferTest: OK\n";

require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Document.php';
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Method/Cc.php';
class TestCc extends Maho_Asaas_Model_Method_Cc {
    public function __construct(public Maho_Asaas_Model_Api_Client $client) {}
    protected function api($order): Maho_Asaas_Model_Api_Client { return $this->client; }
    protected function withOrderLock($order, callable $callback) { return $callback(); }
}
$requests = [];
$client = new Maho_Asaas_Model_Api_Client('test', true, function ($method, $url, $headers, $body) use (&$requests) {
    $requests[] = [$method, $url, $body];
    if ($method === 'POST') return [200, '{"id":"pay_x_123","status":"CONFIRMED","installment":"2765d086-c7c5-5cca-898a-4262d212587c"}'];
    if (str_ends_with($url, '/customers/cus_123')) return [200, '{"id":"cus_123","cpfCnpj":"52998224725"}'];
    return [200, '{"totalCount":0,"data":[]}'];
});
Mage::$order = new FakeOrder(new FakePayment());
Mage::$order->payment->data = ['asaas_customer_id' => 'cus_123', 'asaas_card_token_enc' => 'test-token', 'asaas_card_confirmation_hash' => 'confirmation-hash', 'asaas_installment_count' => 3, 'asaas_remote_ip' => '8.8.8.8', 'asaas_doc_number' => '52998224725'];
Mage::$quote = new class { public $payment; public function __construct() { $this->payment = new FakePayment(); $this->payment->data = Mage::$order->payment->data; } public function load($id) { return $this; } public function getId() { return 8; } public function getPayment() { return $this->payment; } };
(new TestCc($client))->createPayment(Mage::$order);
$stored = Mage::$order->payment->data;
if (($stored['asaas_attempt'] ?? '') !== 'ready' || ($stored['asaas_installment_id'] ?? '') !== '2765d086-c7c5-5cca-898a-4262d212587c' || isset($stored['asaas_card_token_enc'])) throw new RuntimeException('Card data or installment not persisted safely');
$payload = json_decode($requests[2][2], true);
if (($payload['remoteIp'] ?? '') !== '8.8.8.8' || ($payload['installmentCount'] ?? 0) !== 3 || isset($payload['value'])) throw new RuntimeException('Card payload invalid');
echo "Card charge: OK\n";

Mage::$order = new FakeOrder(new FakePayment());
Mage::$order->payment->data = ['asaas_customer_id'=>'cus_123', 'asaas_card_token_enc'=>'test-token', 'asaas_card_confirmation_hash'=>'confirmation-hash', 'asaas_installment_count'=>3, 'asaas_remote_ip'=>'8.8.8.8', 'asaas_doc_number'=>'52998224725'];
$before = count($requests);
(new TestCc($client))->createPayment(Mage::$order);
if (Mage::$order->payment->data['asaas_attempt'] !== 'needs_review' || count($requests) !== $before) throw new RuntimeException('Consumed quote token reused');
echo "Quote token consumption: OK\n";
