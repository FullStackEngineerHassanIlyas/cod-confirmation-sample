<?php

declare(strict_types=1);

namespace CodConfirmation;

/** What the buyer can say about the order. */
enum Answer: string
{
    case Yes = 'yes';
    case No = 'no';
}
