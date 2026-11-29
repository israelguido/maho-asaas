<?php
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Webhook/Validation.php';
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Webhook/Processor.php';
class StubPayment {
    public array $info = ['asaas_payment_id'=>'pay_x_123', 'asaas_customer_id'=>'cus_123'];
    public string $method = 'maho_asaas_pix';
    public function getMethod() { return $this->method; }
    public function getAdditionalInformation($k) { return $this->info[$k] ?? null; }
    public function setAdditionalInformation($k, $v) { $this->info[$k] = $v; return $this; }
}
class StubInvoice {
    public int $calls = 0;
    public function register() { return $this; }
    public function pay() { $this->calls++; return $this; }
    public function setTransactionId($id) { return $this; }
}
class StubOrder {
    public StubPayment $payment;
    public int $invoices = 0;
    public function __construct() { $this->payment = new StubPayment(); }
    public function getId() { return 1; }
    public function getStoreId() { return 1; }
    public function getIncrementId() { return '10001'; }
    public function getPayment() { return $this->payment; }
    public function getGrandTotal() { return '100.00'; }
    public function getInvoiceCollection() { return new class($this) { public function __construct(private $order) {} public function getSize() { return $this->order->invoices; } }; }
    public function canInvoice() { return true; }
    public function prepareInvoice() { $this->invoices++; return new StubInvoice(); }
    public function setState(...$args) { return $this; }
    public function save() { return $this; }
}
class Mage_Sales_Model_Order { const STATE_PROCESSING='processing'; }
class Mage {
    public static StubOrder $order;
    public static function getModel($name) {
        if ($name === 'sales/order') return new class { public function loadByIncrementId($id) { return Mage::$order; } };
        return new class { public function addObject($o) { return $this; } public function save() {} };
    }
}
class StubClient {
    public array $installments = [];
    public array $payment = ['id'=>'pay_x_123','customer'=>'cus_123','externalReference'=>'10001','value'=>100.0,'status'=>'CONFIRMED'];
    public function request($method, $path, $data = null) { if (str_starts_with($path, '/installments/')) return $this->installments; if (str_starts_with($path, '/subscriptions/')) return ['id'=>'sub_x_123','customer'=>'cus_123','externalReference'=>'10001']; return $this->payment; }
}
class TestProcessor extends Maho_Asaas_Model_Webhook_Processor {
    protected function withOrderLock(string $reference, callable $callback): void { $callback(); }
}
Mage::$order = new StubOrder();
$client = new StubClient();
$processor = new TestProcessor($client);
$processor->process('evt_1', 'pay_x_123', 1);
$processor->process('evt_1', 'pay_x_123', 1);
if (Mage::$order->invoices !== 1) throw new RuntimeException('Webhook duplicate invoiced twice');
Mage::$order = new StubOrder();
$client->payment['value'] = 99.99;
try { $processor->process('evt_2', 'pay_x_123', 1); throw new RuntimeException('Invalid amount accepted'); } catch (UnexpectedValueException $e) {}
if (Mage::$order->invoices !== 0) throw new RuntimeException('Mismatched payment invoiced');
Mage::$order = new StubOrder();
$client->payment['value'] = 100;
$client->payment['customer'] = 'cus_other';
try { $processor->process('evt_3', 'pay_x_123', 1); throw new RuntimeException('Invalid customer accepted'); } catch (UnexpectedValueException $e) {}
Mage::$order = new StubOrder();
Mage::$order->payment->method = 'maho_asaas_subscription';
Mage::$order->payment->info = ['asaas_customer_id'=>'cus_123','asaas_subscription_id'=>'sub_x_123','asaas_first_due_date'=>'2026-12-01'];
$client->payment = ['id'=>'pay_x_123','customer'=>'cus_123','subscription'=>'sub_x_123','dueDate'=>'2026-12-01','value'=>100.00,'status'=>'CONFIRMED'];
$processor->process('evt_4', 'pay_x_123', 1);
if (Mage::$order->invoices !== 1 || Mage::$order->payment->info['asaas_payment_id'] !== 'pay_x_123') throw new RuntimeException('First subscription payment not reconciled');
$client->payment['id'] = 'pay_x_456';
$client->payment['dueDate'] = '2027-01-01';
$processor->process('evt_5', 'pay_x_456', 1);
if (Mage::$order->invoices !== 1) throw new RuntimeException('Recurring payment invoiced twice');
Mage::$order = new StubOrder();
Mage::$order->payment->method = 'maho_asaas_cc';
Mage::$order->payment->info['asaas_installment_id'] = 'ins_123';
Mage::$order->payment->info['asaas_installment_count'] = 2;
$first = ['id'=>'pay_x_123','customer'=>'cus_123','externalReference'=>'10001','value'=>50,'status'=>'CONFIRMED','installment'=>'ins_123'];
$second = ['id'=>'pay_x_456','customer'=>'cus_123','externalReference'=>'10001','value'=>50,'status'=>'PENDING','installment'=>'ins_123'];
$client->payment = $first;
$client->installments = ['hasMore'=>false, 'totalCount'=>2, 'data'=>[$first, $second]];
$processor->process('evt_6','pay_x_123',1);
if (Mage::$order->invoices !== 0) throw new RuntimeException('Pending installment invoiced');
$second['status'] = 'CONFIRMED';
$client->payment = $second;
$client->installments['data'] = [$first, $second];
$processor->process('evt_7','pay_x_456',1);
$processor->process('evt_7','pay_x_456',1);
if (Mage::$order->invoices !== 1) throw new RuntimeException('Paid installments not invoiced once');
Mage::$order = new StubOrder();
Mage::$order->payment->method = 'maho_asaas_cc';
Mage::$order->payment->info['asaas_installment_id'] = 'ins_123';
Mage::$order->payment->info['asaas_installment_count'] = 2;
$client->installments['data'][1]['value'] = 49.99;
try { $processor->process('evt_8','pay_x_456',1); throw new RuntimeException('Wrong installment total accepted'); } catch (UnexpectedValueException $e) {}
if (Mage::$order->invoices !== 0) throw new RuntimeException('Wrong amount invoiced');
$client->installments['data'][1]['value'] = 50;
$client->installments['hasMore'] = true;
try { $processor->process('evt_9','pay_x_456',1); throw new RuntimeException('Partial installment list accepted'); } catch (UnexpectedValueException $e) {}
$client->installments['hasMore'] = false;
$client->payment['status'] = 'REFUNDED';
$processor->process('evt_10','pay_x_456',1);
if (Mage::$order->invoices !== 0) throw new RuntimeException('Refunded installment invoiced');
foreach (['REFUNDED', 'CANCELLED', 'PENDING'] as $status) {
    Mage::$order = new StubOrder();
    $client->payment = ['id'=>'pay_x_123','customer'=>'cus_123','externalReference'=>'10001','value'=>100,'status'=>$status];
    $processor->process('event_'.$status, 'pay_x_123', 1);
    if (Mage::$order->invoices !== 0) throw new RuntimeException('Unpaid status invoiced');
}
echo "WebhookProcessorTest: OK\n";
