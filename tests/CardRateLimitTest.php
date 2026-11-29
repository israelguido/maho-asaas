<?php
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Card/RateLimit.php';
class CardRateDbStub {
    public array $events = []; public array $locks = []; public bool $denyLock = false; public int $now = 200000;
    public function fetchOne($sql, $bind = []) {
        if (str_contains($sql, 'GET_LOCK')) { if ($this->denyLock || isset($this->locks[$bind[0]])) return 0; $this->locks[$bind[0]] = true; return 1; }
        if (str_contains($sql, 'RELEASE_LOCK')) { unset($this->locks[$bind[0]]); return 1; }
        if (str_contains($sql, 'UNIX_TIMESTAMP')) return $this->now;
        if (str_contains($sql, 'COUNT(*)')) return count(array_filter($this->events, fn($event) => $event['identity_hash'] === $bind[0] && $event['attempted_at'] > $bind[1]));
        throw new RuntimeException('Unexpected query');
    }
    public function insert($table, $row) { $this->events[] = $row; }
    public function query($sql, $bind) { $this->events = array_values(array_filter($this->events, fn($event) => $event['attempted_at'] >= $bind[0])); }
}
$db = new CardRateDbStub(); $limit = new Maho_Asaas_Model_Card_RateLimit($db, 'safe_table', 'test-key');
for ($i = 0; $i < 5; $i++) if (!$limit->attempt('203.0.113.10', 'session-a', 'quote-a')) throw new RuntimeException('Allowed request blocked');
if ($limit->attempt('203.0.113.10', 'session-a', 'quote-a')) throw new RuntimeException('Quote limit bypassed');
if (!$limit->attempt('203.0.113.10', 'session-b', 'quote-b')) throw new RuntimeException('Other quote blocked prematurely');
$db->now += 3601;
if (!$limit->attempt('203.0.113.10', 'session-a', 'quote-a')) throw new RuntimeException('Expired attempts not cleared');
$db->denyLock = true;
if ($limit->attempt('203.0.113.11', 'session-c', 'quote-c')) throw new RuntimeException('Lock failure accepted');
if ($db->locks) throw new RuntimeException('Locks leaked');
echo "CardRateLimitTest: OK\n";
