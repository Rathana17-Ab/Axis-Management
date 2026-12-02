<?php

namespace App\Enums;

enum TelegramDeliveryStatus: string
{
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';
}
