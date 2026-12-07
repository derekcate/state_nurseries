<?php

namespace App\Enums;

enum StateStatus: string
{
    case HasNursery = 'has_nursery';
    case StateLinked = 'state_linked';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::HasNursery => 'State nursery',
            self::StateLinked => 'State-linked option',
            self::None => 'No state nursery',
        };
    }
}
