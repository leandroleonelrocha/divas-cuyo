<?php

namespace App\Support;

class BodyMeasurements
{
    public static function parse(?string $value): ?array
    {
        if (! preg_match('/^\s*(\d{1,3})\s*[-–—\/xX]\s*(\d{1,3})\s*[-–—\/xX]\s*(\d{1,3})\s*$/u', $value ?? '', $matches)) {
            return null;
        }

        $values = array_map('intval', array_slice($matches, 1));
        if (min($values) < 1 || max($values) > 300) {
            return null;
        }

        return array_combine(['bust_cm', 'waist_cm', 'hips_cm'], $values);
    }
}
