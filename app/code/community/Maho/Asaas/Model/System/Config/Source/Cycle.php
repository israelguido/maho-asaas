<?php

class Maho_Asaas_Model_System_Config_Source_Cycle
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'WEEKLY', 'label' => 'Semanal'],
            ['value' => 'BIWEEKLY', 'label' => 'Quinzenal'],
            ['value' => 'MONTHLY', 'label' => 'Mensal'],
            ['value' => 'BIMONTHLY', 'label' => 'Bimestral'],
            ['value' => 'QUARTERLY', 'label' => 'Trimestral'],
            ['value' => 'SEMIANNUALLY', 'label' => 'Semestral'],
            ['value' => 'YEARLY', 'label' => 'Anual'],
        ];
    }
}
