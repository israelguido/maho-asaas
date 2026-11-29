<?php

class Maho_Asaas_Model_Card_RateLimit
{
    public function __construct(private $connection, private string $table, private string $secret)
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/D', $table) || $secret === '') throw new InvalidArgumentException('Invalid rate limit configuration');
    }

    public function attempt(string $ip, string $sessionId, string $quoteId): bool
    {
        $binaryIp = @inet_pton($ip);
        if ($binaryIp === false || $sessionId === '' || $quoteId === '') return false;
        $limits = [
            hash_hmac('sha256', 'ip:' . $binaryIp, $this->secret) => 20,
            hash_hmac('sha256', 'session:' . $sessionId, $this->secret) => 8,
            hash_hmac('sha256', 'quote:' . $quoteId, $this->secret) => 5,
        ];
        ksort($limits);
        $locked = [];
        try {
            foreach ($limits as $identity => $maximum) {
                $lock = 'asaas_rate_' . substr($identity, 0, 40);
                if ((int) $this->connection->fetchOne('SELECT GET_LOCK(?, 3)', [$lock]) !== 1) return false;
                $locked[] = $lock;
            }
            $now = (int) $this->connection->fetchOne('SELECT UNIX_TIMESTAMP()');
            if ($now <= 0) throw new RuntimeException('Invalid database time');
            foreach ($limits as $identity => $maximum) {
                $count = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM `' . $this->table . '` WHERE identity_hash = ? AND attempted_at > ?', [$identity, $now - 3600]);
                if ($count >= $maximum) return false;
            }
            foreach ($limits as $identity => $maximum) {
                $this->connection->insert($this->table, ['identity_hash' => $identity, 'attempted_at' => $now]);
            }
            $this->connection->query('DELETE FROM `' . $this->table . '` WHERE attempted_at < ? LIMIT 1000', [$now - 86400]);
            return true;
        } finally {
            foreach (array_reverse($locked) as $lock) $this->connection->fetchOne('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }
}
