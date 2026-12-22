<?php

declare(strict_types=1);

namespace CodConfirmation;

use DomainException;

/** The rules do not allow this step for this order. The message is safe to show to the seller. */
final class OrderRefused extends DomainException {}
