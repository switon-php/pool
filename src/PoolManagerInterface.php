<?php

declare(strict_types=1);

namespace Switon\Pooling;

use Switon\Core\Attribute\AiEntry;
use Switon\Pooling\Exception\BusyException;
use Switon\Pooling\Exception\FullException;
use Switon\Pooling\Exception\InvalidSizeException;
use Switon\Pooling\Exception\PoolAlreadyExistsException;
use Switon\Pooling\Exception\PoolNotFoundException;

/**
 * Contract for managing reusable resource pools by owner and type.
 *
 * Each owner instance has a separate pool per type. Use add() to seed it.
 * Borrow with guard() unless the caller needs to pair acquire() and release() manually.
 *
 * Road-signs:
 * - scoped borrowing / automatic return: PoolGuard
 * - coroutine waiting / LIFO reuse: Stack
 * - pool contention: ResourceBusy
 * - return failures: ResourceReturnFailed
 * - wait and hold times: ResourceAcquired / ResourceReturned
 *
 * @see \Switon\Pooling\PoolManager
 * @see \Switon\Pooling\PoolGuard
 * @see \Switon\Sync\Stack
 * @see \Switon\Pooling\Exception
 * @see \Switon\Db\Client
 * @see \Switon\Redis\Client
 * @see \Switon\HttpClient\HttpClient Typical consumer
 * @see \Switon\Pooling\Event\ResourceAcquiring
 * @see \Switon\Pooling\Event\ResourceAcquired
 * @see \Switon\Pooling\Event\ResourceReturned
 * @see \Switon\Pooling\Event\ResourceReturnFailed
 * @see \Switon\Pooling\Event\ResourceBusy
 *
 * @template TParent of object
 * @template TResource of object&\Switon\Core\OwnerAwareInterface
 */
#[AiEntry('pool', 'pooling', 'connection-pool', 'resource-pool')]
interface PoolManagerInterface
{
    /**
     * Forget one pool or all pools for the owner. Return outstanding resources first.
     * Removal does not wait for borrowers or invalidate their guards.
     *
     * @param object $owner Pool owner object
     * @param string|null $type Pool type to remove, null removes all types
     */
    public function remove(object $owner, ?string $type = null): void;

    /**
     * Create an empty pool with a fixed capacity.
     *
     * @param object $owner Pool owner object
     * @param int $capacity Maximum number of connections
     * @param string $type Pool type identifier
     *
     * @throws InvalidSizeException If capacity is less than 1
     * @throws PoolAlreadyExistsException If pool already exists
     */
    public function create(object $owner, int $capacity, string $type = 'default'): void;

    /**
     * Add connection instances to pool.
     *
     * Creates the pool automatically when it does not exist (capacity equals `$size`),
     * makes the first instance from `$sample`, then clones it for any remaining slots.
     * Construction or cloning failure leaves the pool unchanged.
     *
     * Seed before lending resources. The capacity check counts only idle entries,
     * so filling borrowed slots can cause a later `release()` to fail.
     * Call `create()` first to reserve more capacity than the initial batch.
     *
     * @param object $owner Pool owner object
     * @param TResource|array{0: class-string, 1?: array<string, mixed>} $sample Connection instance or [className, parameters]
     * @param int $size Number of connections to add
     * @param string $type Pool type identifier
     *
     * @throws InvalidSizeException If size is less than 1
     * @throws FullException If pool capacity exceeded
     */
    public function add(object $owner, object|array $sample, int $size = 1, string $type = 'default'): void;

    /**
     * Release (return) resource instance to pool.
     *
     * Pair with acquire() using the same owner and type. For guard(), close the guard instead.
     * A `ResourceReturned` listener runs after the resource is available again.
     * If that listener throws, retrying the return could lend the same object twice.
     *
     * @param object $owner Pool owner object
     * @param TResource $instance Resource instance to return
     * @param string $type Pool type identifier
     * @param float|null $elapsed Borrowed elapsed time in seconds, null when unavailable
     *
     * @throws PoolNotFoundException If pool doesn't exist
     * @throws FullException If pool is already full
     */
    public function release(object $owner, object $instance, string $type = 'default', ?float $elapsed = null): void;

    /**
     * Acquire resource instance from pool.
     *
     * The caller owns the resource only after this method returns. If a
     * `ResourceAcquired` listener throws, the manager returns the resource if space
     * remains and propagates the original listener exception.
     *
     * @param object $owner Pool owner object
     * @param float|null $timeout Wait in seconds in a coroutine. Null or non-positive tries immediately. Outside coroutines, always immediate.
     * @param string $type Pool type identifier
     *
     * @return TResource Resource instance
     *
     * @throws PoolNotFoundException If pool doesn't exist
     * @throws BusyException If no resources available within timeout
     */
    public function acquire(object $owner, ?float $timeout = null, string $type = 'default'): object;

    /**
     * Guard a pooled resource with automatic return.
     *
     * Keep the guard alive while using its resource. Call `close()` to observe
     * return failures. Destruction attempts the return once and suppresses errors.
     *
     * @param TParent $owner Pool owner object
     * @param float|null $timeout Wait in seconds in a coroutine. Null or non-positive tries immediately. Outside coroutines, always immediate.
     * @param string $type Pool type identifier
     *
     * @return PoolGuard<TParent, TResource> Pool guard with auto-return capability
     *
     * @throws PoolNotFoundException If pool doesn't exist
     * @throws BusyException If no resources available within timeout
     */
    public function guard(object $owner, ?float $timeout = null, string $type = 'default'): PoolGuard;

    /**
     * Check if pool is empty (no available resources).
     *
     * @param object $owner Pool owner object
     * @param string $type Pool type identifier
     *
     * @return bool True if pool has no available resources
     *
     * @throws PoolNotFoundException If pool doesn't exist
     */
    public function isEmpty(object $owner, string $type = 'default'): bool;

    /**
     * Check if pool exists.
     *
     * @param object $owner Pool owner object
     * @param string $type Pool type identifier
     *
     * @return bool True if pool exists
     */
    public function exists(object $owner, string $type = 'default'): bool;

    /**
     * Return the configured capacity regardless of how many resources are available.
     *
     * @param object $owner Pool owner object
     * @param string $type Pool type identifier
     *
     * @return int Pool capacity
     *
     * @throws PoolNotFoundException If pool doesn't exist
     */
    public function size(object $owner, string $type = 'default'): int;
}
