<?php
class Maho_Asaas_Model_Method_Boleto extends Maho_Asaas_Model_Method_Transfer
{
    protected $_code = 'maho_asaas_boleto';
    protected function billingType(): string { return 'BOLETO'; }
}
