<?php

declare(strict_types=1);

namespace Switon\Pooling;

use Switon\Core\Exception\MisuseException;
use Throwable;

use function microtime;

/**
 * Guard for a pooled resource with automatic return on destruction.
 *
 * Keep the guard alive while using its resource. After close(), another borrower
 * may already hold it. Only forwarded calls can be checked for use after close.
 *
 * @template TParent of object
 * @template TResource of object&\Switon\Core\OwnerAwareInterface
 *
 * @mixin TResource
 *
 * @see \Switon\Pooling\PoolManagerInterface
 * @see \Switon\Pooling\PoolManager
 *
 * @property-read TParent $parent
 * @property-read TResource $resource
 */
class PoolGuard
{
    /** Whether this guard has attempted to return its resource. */
    protected bool $closed = false;
    protected float $borrowedAt;
    protected ?float $elapsed = null;

    /**
     * Create pool guard that auto-returns resource to pool.
     *
     * @param PoolManagerInterface<TParent, TResource> $poolManager Pool manager for returning resource
     * @param TParent $parent The original client instance that owns the pool
     * @param TResource $resource The resource borrowed from the pool
     * @param string $type Pool type identifier
     */
    public function __construct(
        protected PoolManagerInterface $poolManager,
        public readonly object $parent,
        public readonly object $resource,
        protected string $type = 'default'
    ) {
        $this->borrowedAt = microtime(true);
    }

    /** Subclasses must not clone a guard. Both copies would return the same resource. */
    protected function __clone()
    {
    }

    /**
     * Returns the borrow time in seconds, frozen at the first close().
     */
    public function getElapsed(): float
    {
        return $this->elapsed ?? (microtime(true) - $this->borrowedAt);
    }

    /**
     * Returns the borrowed resource to the pool.
     *
     * Return is attempted once, even if a listener throws.
     */
    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        // A return listener can throw after another borrower has taken the resource.
        $this->elapsed = $this->getElapsed();
        $this->closed = true;
        $this->poolManager->release($this->parent, $this->resource, $this->type, $this->elapsed);
    }

    /**
     * Alias of <code>close()</code>.
     */
    public function release(): void
    {
        $this->close();
    }

    /**
     * Suppress release failures during destruction. Call `close()` explicitly to observe them.
     */
    public function __destruct()
    {
        try {
            $this->close();
        } catch (Throwable) {
            // Never throw from destructors: pool may have been removed,
            // container may be shutting down, or the pool may be full.
        }
    }

    /**
     * Forward method calls to the underlying resource.
     *
     * Allows transparent access without reading <code>$resource</code> directly.
     *
     * @param string $method Method name
     * @param array<int|string, mixed> $arguments Method arguments
     *
     * @return mixed Method result
     *
     * @throws MisuseException If the guard is closed
     */
    public function __call(string $method, array $arguments): mixed
    {
        if ($this->closed) {
            MisuseException::raise('Cannot call {method}() on a closed pool guard', ['method' => $method]);
        }

        return $this->resource->$method(...$arguments);
    }
}
