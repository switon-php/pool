<?php

declare(strict_types=1);

namespace Switon\Pooling\Exception;

use Switon\Pooling\Exception;

/**
 * Raised when pool capacity or batch size is less than one.
 *
 * @see \Switon\Pooling\Exception
 * @see \Switon\Pooling\PoolManager
 */
class InvalidSizeException extends Exception
{
}
