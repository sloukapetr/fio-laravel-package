<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Exceptions;

use Throwable;

/**
 * Marker for Fio-specific exceptions. Transport failures use the bank-core
 * exceptions so the application can catch them in one place.
 */
interface FioException extends Throwable {}
