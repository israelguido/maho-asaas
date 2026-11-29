<?php
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Document.php';
require __DIR__ . '/../app/code/community/Maho/Asaas/Model/Card/Tokenization.php';
class CardApiStub {
    public array $calls = [];
    public function request($method, $path, $data = null) {
        $this->calls[] = [$method, $path, $data];
        if (str_starts_with($path, '/customers?')) return ['totalCount' => 0, 'data' => []];
        if ($path === '/customers') return ['id' => 'cus_123'];
        if ($path === '/creditCard/tokenizeCreditCard') return ['creditCardToken' => 'token-123'];
        throw new RuntimeException('Unexpected route');
    }
}
$api = new CardApiStub();
$buyer = ['name'=>'Maria Silva','cpfCnpj'=>'52998224725','email'=>'maria@example.com','phone'=>'11999999999','postalCode'=>'01310930','addressNumber'=>'100','address'=>'Rua A','province'=>'Centro','reference'=>'quote-site-1'];
$card = ['holderName'=>'Maria Silva','number'=>'4111111111111111','expiryMonth'=>'12','expiryYear'=>'2035','ccv'=>'123'];
$service = new Maho_Asaas_Model_Card_Tokenization();
$result = $service->tokenize($api, $buyer, $card, '203.0.113.10');
if ($result !== ['customer'=>'cus_123','token'=>'token-123'] || count($api->calls) !== 3 || $api->calls[2][2]['remoteIp'] !== '203.0.113.10') throw new RuntimeException('Tokenization request invalid');
$before = count($api->calls);
try { $service->tokenize($api, $buyer, array_replace($card, ['ccv'=>'x']), '203.0.113.10'); throw new RuntimeException('Invalid card accepted'); } catch (InvalidArgumentException $e) {}
if (count($api->calls) !== $before) throw new RuntimeException('API called with invalid card');
try { $service->tokenize($api, $buyer, $card, 'not-an-ip'); throw new RuntimeException('Invalid IP accepted'); } catch (InvalidArgumentException $e) {}
echo "CardTokenizationTest: OK\n";
