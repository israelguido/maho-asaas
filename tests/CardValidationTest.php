<?php
namespace Maho { class DataObject { public function __construct(private array $data) {} public function getData($key) { return $this->data[$key] ?? null; } } }
namespace {
class Mage_Payment_Model_Method_Abstract {}
class Mage { public static function throwException($message) { throw new \RuntimeException($message); } }
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Method/Abstract.php';
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Method/Cc.php';
class FakeCardInfo {
    public function __construct(public array $data) {}
    public function getAdditionalInformation($key) { return $this->data[$key] ?? null; }
}
class FakeCardMethod extends Maho_Asaas_Model_Method_Cc {
    public function __construct(public $info) {}
    public function getInfoInstance() { return $this->info; }
    public function getConfigData($key, $storeId = null) { return 6; }
}
$method = new FakeCardMethod(new FakeCardInfo(['asaas_card_confirmation_hash'=>hash('sha256', 'correct'), 'asaas_installment_count'=>3]));
$method->assignData(['asaas_card_confirmation'=>'correct', 'asaas_installment_count'=>12]);
if ($method->getInfoInstance()->data['asaas_installment_count'] !== 3) throw new \RuntimeException('Client installment override accepted');
try { $method->assignData(['asaas_card_confirmation'=>'wrong']); throw new \RuntimeException('Wrong confirmation accepted'); } catch (\RuntimeException $e) { if ($e->getMessage() === 'Wrong confirmation accepted') throw $e; }
if (!$method->canUseForCurrency('BRL') || $method->canUseForCurrency('USD')) throw new \RuntimeException('Currency check failed');
echo "CardValidationTest: OK\n";
}
