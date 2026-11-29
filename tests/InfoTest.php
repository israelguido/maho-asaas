<?php
class Mage_Payment_Block_Info {
    public $info;
    public function getInfo() { return $this->info; }
}
class InfoData {
    public function __construct(public array $data) {}
    public function getAdditionalInformation($key) { return $this->data[$key] ?? null; }
}
require __DIR__ . '/../app/code/community/Maho/Asaas/Block/Info.php';
$block = new Maho_Asaas_Block_Info();
$block->info = new InfoData(['asaas_pix_image' => base64_encode("\x89PNG\r\n\x1a\nhello"), 'asaas_boleto_url' => 'https://sandbox.asaas.com/b/pdf/123']);
if (!$block->qrImage() || !$block->boletoUrl()) throw new RuntimeException('Valid payment details rejected');
$block->info = new InfoData(['asaas_pix_image' => base64_encode('<svg onload=alert(1)>'), 'asaas_boleto_url' => 'https://asaas.com.attacker.test/']);
if ($block->qrImage() !== '' || $block->boletoUrl() !== '') throw new RuntimeException('Unsafe payment details accepted');
echo "InfoTest: OK\n";
class Mage {
    public static array $charges = [];
    public static function helper($name) { return new class {
        public function apiClient($id) { return new class {
            public function request($method, $path) {
                if (str_contains($path, '/identificationField')) return ['identificationField' => '12345'];
                return ['data' => Mage::$charges];
            }
        }; }
    }; }
}
class SubscriptionOrder {
    public function getPayment() { return new class { public function getMethod() { return 'maho_asaas_subscription'; } }; }
    public function getStoreId() { return 1; }
    public function getGrandTotal() { return 25; }
}
class SubscriptionInfo extends InfoData { public function getOrder() { return new SubscriptionOrder(); } }
$block->info = new SubscriptionInfo(['asaas_subscription_id'=>'sub_123', 'asaas_first_due_date'=>'2026-12-01', 'asaas_customer_id'=>'cus_123']);
Mage::$charges = [['id'=>'pay_123', 'subscription'=>'sub_123', 'customer'=>'cus_123', 'billingType'=>'BOLETO', 'dueDate'=>'2026-12-01', 'value'=>25, 'bankSlipUrl'=>'https://sandbox.asaas.com/b/pdf/123']];
if (($block->firstSubscriptionBoleto()['line'] ?? '') !== '12345') throw new RuntimeException('First subscription boleto unavailable');
Mage::$charges[0]['customer'] = 'cus_wrong';
if ($block->firstSubscriptionBoleto() !== []) throw new RuntimeException('Wrong customer boleto accepted');
echo "Subscription boleto: OK\n";
