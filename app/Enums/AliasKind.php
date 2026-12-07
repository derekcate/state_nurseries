<?php

namespace App\Enums;

enum AliasKind: string
{
    case Common = 'common';
    case Scientific = 'scientific';
    case Trade = 'trade';
    case Catalog = 'catalog';
}
