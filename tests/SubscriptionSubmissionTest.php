<?php
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Subscription/Submitter.php';
class SubscriptionPaymentStub {
    public array $data = []; public int $saves = 0; public bool $failSave = false;
    public function getAdditionalInformation($key) { return $this->data[$key] ?? null; }
    public function setAdditionalInformation($key, $value) { $this->data[$key] = $value; return $this; }
    public function save() { if ($this->failSave) throw new RuntimeException('save failure'); $this->saves++; }
}
$submitter = new Maho_Asaas_Model_Subscription_Submitter();
$payment = new SubscriptionPaymentStub(); $calls = 0;
$create = function () use (&$calls) { $calls++; return ['id' => 'sub_123']; };
if (!$submitter->submit($payment, 'cus_123', '2026-12-10', $create) || $calls !== 1 || $payment->data['asaas_subscription_id'] !== 'sub_123' || $payment->data['asaas_subscription_state'] !== 'created' || $payment->saves !== 2) throw new RuntimeException('Subscription submission failed');
if ($submitter->submit($payment, 'cus_123', '2026-12-10', $create) || $calls !== 1) throw new RuntimeException('Duplicate subscription submitted');
$uncertain = new SubscriptionPaymentStub();
try { $submitter->submit($uncertain, 'cus_123', '2026-12-10', function () { throw new RuntimeException('timeout'); }); } catch (RuntimeException $e) {}
if ($uncertain->data['asaas_subscription_state'] !== 'creating' || $submitter->submit($uncertain, 'cus_123', '2026-12-10', $create) || $calls !== 1) throw new RuntimeException('Uncertain operation retried');
$failed = new SubscriptionPaymentStub(); $failed->failSave = true;
try { $submitter->submit($failed, 'cus_123', '2026-12-10', $create); } catch (RuntimeException $e) {}
if ($calls !== 1) throw new RuntimeException('Submitted without durable intent');
echo "SubscriptionSubmissionTest: OK\n";
