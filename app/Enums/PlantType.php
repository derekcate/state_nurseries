<?php

namespace App\Enums;

enum PlantType: string
{
    case Conifer = 'conifer';
    case Hardwood = 'hardwood';
    case Shrub = 'shrub';
    case Vine = 'vine';
    case Grass = 'grass';
    case Forb = 'forb';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Conifer => 'Conifer',
            self::Hardwood => 'Hardwood tree',
            self::Shrub => 'Shrub',
            self::Vine => 'Vine',
            self::Grass => 'Grass',
            self::Forb => 'Wildflower',
            self::Other => 'Other',
        };
    }
}
