<?php

namespace App\Enums;

enum CardStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Expired = 'expired';
}
