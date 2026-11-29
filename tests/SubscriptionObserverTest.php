<?php
class Mage {
    public const LOG_ERROR = 3;
    public static object $history;
    public static function log(...$args): void {}
    public static function getModel($model) { if ($model !== 'sales/order_status_history') throw new RuntimeException('Unexpected model'); return self::$history; }
}
class Maho_Asaas_Model_Method_Subscription { public function createAfterOrder($order): void { throw new RuntimeException('timeout'); } }
class ObserverHistoryStub {
    public bool $saved = false;
    public function setParentId($value) { return $this; }
    public function setStatus($value) { return $this; }
    public function setComment($value) { return $this; }
    public function save() { $this->saved = true; }
}
class ObserverOrderStub {
    public function getId() { return 12; }
    public function getStatus() { return 'pending_payment'; }
    public function getPayment() { return new class { public function getMethod() { return 'maho_asaas_subscription'; } }; }
    public function save() { throw new RuntimeException('Stale order must not be saved'); }
}
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Subscription/Observer.php';
Mage::$history = new ObserverHistoryStub();
$order = new ObserverOrderStub();
$observer = new class($order) { public function __construct(private $order) {} public function getEvent() { return $this; } public function getOrder() { return $this->order; } };
(new Maho_Asaas_Model_Subscription_Observer())->afterOrder($observer);
if (!Mage::$history->saved) throw new RuntimeException('Failure was not recorded independently');
echo "SubscriptionObserverTest: OK\n";
