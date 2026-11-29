<?php
class Mage_Core_Helper_Abstract {}
class Mage {
    public static array $config = [];
    public static function getStoreConfig($path, $store = null) { return self::$config[$path] ?? null; }
    public static function helper($name) { return new class { public function decrypt($value) { return 'decrypted-' . $value; } }; }
}
require __DIR__ . '/../app/code/community/Maho/Asaas/Helper/Data.php';
putenv('ASAAS_SANDBOX_API_KEY');
putenv('ASAAS_PRODUCTION_API_KEY');
$helper = new Maho_Asaas_Helper_Data();
Mage::$config['payment/maho_asaas/environment'] = 'sandbox';
Mage::$config['payment/maho_asaas/sandbox_api_key'] = 'sandbox-secret';
Mage::$config['payment/maho_asaas/production_api_key'] = 'production-secret';
if ($helper->apiKey() !== 'decrypted-sandbox-secret') throw new RuntimeException('Sandbox key selection failed');
Mage::$config['payment/maho_asaas/environment'] = 'production';
if ($helper->apiKey() !== 'decrypted-production-secret') throw new RuntimeException('Production key selection failed');
putenv('ASAAS_PRODUCTION_API_KEY=environment-secret');
if ($helper->apiKey() !== 'environment-secret') throw new RuntimeException('Environment key selection failed');
putenv('ASAAS_PRODUCTION_API_KEY');
Mage::$config['payment/maho_asaas/environment'] = 'invalid';
try { $helper->apiKey(); throw new RuntimeException('Invalid environment accepted'); } catch (InvalidArgumentException $e) {}
echo "ConfigTest: OK\n";
