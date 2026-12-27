<?php

namespace App\Enum;

enum OrderStatusEnum: string
{
    case Open = 'OPEN';
    case Paid = 'PAID';
    case Cancelled = 'CANCELLED';
}
