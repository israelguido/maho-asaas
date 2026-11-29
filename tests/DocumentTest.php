<?php
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Document.php';
foreach (['52998224725', '11222333000181'] as $document) if (!Maho_Asaas_Model_Document::valid($document)) throw new RuntimeException('Valid document rejected');
foreach (['11111111111','52998224726','11222333000182','123',''] as $document) if (Maho_Asaas_Model_Document::valid($document)) throw new RuntimeException('Invalid document accepted');
echo "DocumentTest: OK\n";
