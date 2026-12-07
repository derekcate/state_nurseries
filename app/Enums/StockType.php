<?php

namespace App\Enums;

enum StockType: string
{
    case Bareroot = 'bareroot';
    case Container = 'container';
    case Plug = 'plug';
    case Seed = 'seed';
    case Cutting = 'cutting';

    public function label(): string
    {
        return match ($this) {
            self::Bareroot => 'Bareroot',
            self::Container => 'Container',
            self::Plug => 'Plug',
            self::Seed => 'Seed',
            self::Cutting => 'Cuttings',
        };
    }
}
