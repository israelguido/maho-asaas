<?php
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Api/Payload.php';
$payload = new Maho_Asaas_Model_Api_Payload();
$single = $payload->payment('cus_123', 'CREDIT_CARD', '125.50', '2026-12-10', '1001', 1, 'token');
if ($single['value'] !== '125.50' || isset($single['totalValue']) || $single['creditCardToken'] !== 'token') throw new RuntimeException('Single payment payload invalid');
$installments = $payload->payment('cus_123', 'CREDIT_CARD', '125.50', '2026-12-10', '1001', 3, 'token');
if ($installments['totalValue'] !== '125.50' || $installments['installmentCount'] !== 3 || isset($installments['value'])) throw new RuntimeException('Installment payload invalid');
try { $payload->payment('cus_123', 'PIX', '0.00', '2026-12-10', '1001'); throw new RuntimeException('Zero amount accepted'); } catch (InvalidArgumentException $e) {}
try { $payload->payment('cus_123', 'PIX', '10.00', '2026-12-10', '1001', 2); throw new RuntimeException('Pix installments accepted'); } catch (InvalidArgumentException $e) {}
echo "PayloadTest: OK\n";
