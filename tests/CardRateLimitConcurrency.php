<?php
require dirname(__DIR__, 3) . '/vendor/autoload.php';
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Card/RateLimit.php';
Mage::app();
$db = Mage::getSingleton('core/resource')->getConnection('core_write');
if (($argv[1] ?? '') === 'worker') {
    $rate = new Maho_Asaas_Model_Card_RateLimit($db, $argv[2], 'test-secret');
    echo $rate->attempt('203.0.113.10', 'test-session', 'test-quote') ? '1' : '0';
    exit;
}
$table = 'asaas_rate_test_' . bin2hex(random_bytes(6));
$db->query('CREATE TABLE `' . $table . '` (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, identity_hash VARCHAR(64) NOT NULL, attempted_at INT UNSIGNED NOT NULL, INDEX (identity_hash, attempted_at), INDEX (attempted_at)) ENGINE=InnoDB');
try {
    $processes = [];
    for ($i = 0; $i < 10; $i++) {
        $process = proc_open([PHP_BINARY, __FILE__, 'worker', $table], [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot start worker');
        fclose($pipes[0]); $processes[] = [$process, $pipes];
    }
    $allowed = 0;
    foreach ($processes as [$process, $pipes]) {
        $result = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || !in_array($result, ['0', '1'], true)) throw new RuntimeException('Rate limit worker failed');
        $allowed += (int) $result;
    }
    if ($allowed !== 5) throw new RuntimeException('Concurrent limit failed: ' . $allowed);
    echo "CardRateLimitConcurrency: OK\n";
} finally {
    $db->query('DROP TABLE `' . $table . '`');
}
