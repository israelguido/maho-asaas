<?php
class Maho_Asaas_Model_Method_Pix extends Maho_Asaas_Model_Method_Transfer
{
    protected $_code = 'maho_asaas_pix';
    protected function billingType(): string { return 'PIX'; }
}
