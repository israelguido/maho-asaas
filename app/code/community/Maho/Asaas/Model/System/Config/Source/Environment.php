<?php
class Maho_Asaas_Model_System_Config_Source_Environment
{
    public function toOptionArray(): array
    {
        return [['value' => 'sandbox', 'label' => 'Sandbox'], ['value' => 'production', 'label' => 'Produção']];
    }
}
