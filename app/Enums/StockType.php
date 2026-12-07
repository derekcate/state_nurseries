<?php

namespace App\Enums;

enum StockType: string
{
    case Bareroot = 'bareroot';
    case Container = 'container';
    case Plug = 'plug';
    case Seed = 'seed';
}
