<?php

namespace App\Enums;

enum SalesMode: string
{
    case OnlineStore = 'online_store';
    case FormPhone = 'form_phone';

    public function label(): string
    {
        return match ($this) {
            self::OnlineStore => 'Online store',
            self::FormPhone => 'Order by form or phone',
        };
    }
}
