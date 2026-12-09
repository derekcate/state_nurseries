<?php

namespace App\Enums;

/** What the link checker found at a nursery's store or info link. */
enum LinkOutcome: string
{
    case Ok = 'ok';                 // answered at the same address
    case Redirected = 'redirected'; // works, but at another address: update nurseries.csv
    case Broken = 'broken';         // an error status (404, 500...) or no connection
    case Unchecked = 'unchecked';   // robots.txt said no, or a certificate problem browsers may not have

    public function label(): string
    {
        return match ($this) {
            self::Ok => 'works',
            self::Redirected => 'redirects',
            self::Broken => 'broken',
            self::Unchecked => 'not checked',
        };
    }
}
