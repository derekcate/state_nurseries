<?php

namespace App\Enums;

enum OperatorType: string
{
    case StateAgency = 'state_agency';
    case StateUniversity = 'state_university';
    case District = 'district';
    case Other = 'other';
}
