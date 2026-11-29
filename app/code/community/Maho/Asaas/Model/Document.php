<?php

class Maho_Asaas_Model_Document
{
    public static function valid(string $value): bool
    {
        $digits = preg_replace('/\D/', '', $value);
        $length = strlen($digits);
        if (!in_array($length, [11, 14], true) || preg_match('/^(\d)\1+$/', $digits)) return false;
        for ($position = $length - 2; $position < $length; $position++) {
            $sum = 0;
            $weight = $length === 11 ? $position + 1 : ($position === 12 ? 5 : 6);
            for ($i = 0; $i < $position; $i++) {
                $sum += (int) $digits[$i] * $weight;
                $weight--;
                if ($length === 14 && $weight < 2) $weight = 9;
            }
            $remainder = $sum % 11;
            $check = $remainder < 2 ? 0 : 11 - $remainder;
            if ((int) $digits[$position] !== $check) return false;
        }
        return true;
    }
}
