<?php
class Mage_Core_Controller_Front_Action {
    public $request; public $response; public bool $validKey = false;
    public function getRequest() { return $this->request; }
    public function getResponse() { return $this->response; }
    protected function _validateFormKey() { return $this->validKey; }
}
class CardRequestStub { public bool $secure = false; public function isSecure() { return $this->secure; } }
class CardResponseStub {
    public int $status = 200; public string $body = '';
    public function setHeader(...$args) { return $this; }
    public function setHttpResponseCode($status) { $this->status = $status; return $this; }
    public function setBody($body) { $this->body = $body; return $this; }
}
require __DIR__ . '/../app/code/community/Maho/Asaas/controllers/CardController.php';
$controller = new Maho_Asaas_CardController(); $controller->request = new CardRequestStub(); $controller->response = new CardResponseStub();
$controller->validKey = true; $controller->tokenizeAction();
if ($controller->response->status !== 403 || json_decode($controller->response->body, true)['success']) throw new RuntimeException('Insecure tokenization accepted');
$controller->request->secure = true; $controller->validKey = false; $controller->response = new CardResponseStub(); $controller->tokenizeAction();
if ($controller->response->status !== 403 || json_decode($controller->response->body, true)['success']) throw new RuntimeException('Missing CSRF token accepted');
echo "CardControllerTest: OK\n";
