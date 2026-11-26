<?php

namespace App\Enums;

enum ModelBodyType: string
{
    case Slim = 'Delgada';
    case Athletic = 'Atlética';
    case Average = 'Media';
    case Curvy = 'Curvilínea';
    case Robust = 'Robusta';

    public static function options(): array
    {
        return array_column(self::cases(), 'value', 'value');
    }
}
