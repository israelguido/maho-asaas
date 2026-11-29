<?php
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Webhook/Validation.php';
$v = new Maho_Asaas_Model_Webhook_Validation();
if (!$v->authenticated('known-secret', 'known-secret') || $v->authenticated('', '') || $v->authenticated('known-secret', 'incorrect')) throw new RuntimeException('Webhook authentication failed');
$payment = ['id'=>'pay_123', 'status'=>'CONFIRMED', 'value'=>100.50, 'externalReference'=>'10000001'];
if (!$v->matches($payment, 'pay_123', '10000001', '100.50')) throw new RuntimeException('Valid payment rejected');
if ($v->matches($payment, 'pay_456', '10000001', '100.50') || $v->matches($payment, 'pay_123', '10000002', '100.50') || $v->matches($payment, 'pay_123', '10000001', '100.51')) throw new RuntimeException('Mismatched payment accepted');
if (!$v->paid('CONFIRMED') || !$v->paid('RECEIVED') || $v->paid('PENDING') || $v->paid('REFUNDED')) throw new RuntimeException('Payment status check failed');
echo "WebhookTest: OK\n";
