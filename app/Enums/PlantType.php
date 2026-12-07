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
}
