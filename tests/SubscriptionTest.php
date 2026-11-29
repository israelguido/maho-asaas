<?php
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Subscription/Terms.php';
$terms = new Maho_Asaas_Model_Subscription_Terms();
$data = $terms->payload('cus_123', '10000001', '125.50', 'MONTHLY', '2026-12-10');
if ($data !== ['customer'=>'cus_123','billingType'=>'BOLETO','value'=>125.50,'cycle'=>'MONTHLY','nextDueDate'=>'2026-12-10','externalReference'=>'10000001','description'=>'Assinatura do pedido 10000001']) throw new RuntimeException('Incorrect subscription payload');
if (!$terms->accepted('1', '125.50', '125.50', 'MONTHLY', 'MONTHLY', '2026-12-10', '2026-12-10')) throw new RuntimeException('Correct consent rejected');
foreach ([['0','125.50','125.50','MONTHLY','MONTHLY','2026-12-10','2026-12-10'], ['1','125.50','125.51','MONTHLY','MONTHLY','2026-12-10','2026-12-10'], ['1','125.50','125.50','MONTHLY','YEARLY','2026-12-10','2026-12-10'], ['1','125.50','125.50','MONTHLY','MONTHLY','2026-12-10','2026-12-11']] as $args) if ($terms->accepted(...$args)) throw new RuntimeException('Changed terms accepted');
foreach ([['cus_123','1','0.00','MONTHLY','2026-12-10'], ['cus_123','1','1.00','INVALID','2026-12-10'], ['cus_123','1','1.00','MONTHLY','2026-02-30'], ['../cus','1','1.00','MONTHLY','2026-12-10']] as $args) {
    try { $terms->payload(...$args); throw new RuntimeException('Invalid subscription accepted'); } catch (InvalidArgumentException $e) {}
}
echo "SubscriptionTest: OK\n";
