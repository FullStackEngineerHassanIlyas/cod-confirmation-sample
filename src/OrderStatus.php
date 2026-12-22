<?php

declare(strict_types=1);

namespace CodConfirmation;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Shipped = 'shipped';
    case Cancelled = 'cancelled';
}
