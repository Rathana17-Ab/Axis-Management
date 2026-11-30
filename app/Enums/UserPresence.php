<?php

namespace App\Enums;

enum UserPresence: string
{
    case Online = 'online';
    case Away = 'away';
    case Offline = 'offline';
}
