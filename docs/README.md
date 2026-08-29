# Pool Package {#pool-package}

Use `Switon\Pooling\PoolManagerInterface` inside a client that reuses connections or other expensive objects.
The client sets up the pool once. Each operation borrows a resource for as long as it needs it.

**Key features:**

- Separate pools by client instance and role.
- Borrow through a guard or pair manual acquisition with cleanup in `finally`.
- Observe wait and hold times without instrumenting each query.

## Installation {#installation}

```bash
composer require switon/pool
```

## Quick Start {#quick-start}

This example assumes an application class `App\Resource\Connection` that implements
`Switon\Core\OwnerAwareInterface`, accepts its owner, and opens its own connection on first use.
Its `query()` returns materialized results that can outlive the connection.

```php
use App\Resource\Connection;
use Switon\Core\Attribute\Autowired;
use Switon\Pooling\PoolManagerInterface;

final class ReportClient
{
    #[Autowired] protected PoolManagerInterface $poolManager;

    public function __construct()
    {
        $this->poolManager->add($this, new Connection($this), size: 4);
    }

    public function query(string $sql): mixed
    {
        $db = $this->poolManager->guard($this, timeout: 1.0);

        return $db->query($sql);
    }
}
```

## Core Concepts {#core-concepts}

### Which pool does a call use? {#owner-and-type}

The key is the **owner object** plus a **type** string. Two instances of `ReportClient` have separate pools.
Omit the type for `default`. To add a second pool on the same client, use the same name on both calls.

```php
$this->poolManager->add($this, $replica, size: 2, type: 'readonly');
$db = $this->poolManager->guard($this, type: 'readonly');
```

### How are the four resources built? {#capacity}

Capacity and batch size must both be positive. The first `add()` sets capacity to its size. The example stores the supplied object and three clones.
With a maker definition, the manager builds one object and clones it in the same way.
If construction or cloning fails, no part of the batch enters the pool.
A later `add()` may grow an existing pool up to its capacity; only idle resources count toward the limit.

```php
$this->poolManager->add($this, [Connection::class, ['owner' => $this]], size: 4);
```

Supply the owner yourself. If the resource already holds a live handle, make sure clones open independent handles.
For individually constructed resources, call `create($owner, 4)` once and then `add()` each object separately.

### How long can I use the connection? {#guard}

Keep the `PoolGuard` alive through the last use, including iteration over a lazy result.
Each guard represents one borrow. It cannot be cloned, and its `parent` and `resource` references are read-only.
With a typed `PoolManagerInterface<Client, Connection>`, PHPStan checks forwarded calls
against `Connection` and infers their return types. The guard forwards unknown methods to the resource. Its own `close()` and `release()` both return the resource early.
Otherwise destruction attempts the return. Calling a forwarded method after close raises `Switon\Core\Exception\MisuseException`.

When a library requires the concrete object, pass `$guard->resource` while retaining the guard.
Avoid `$db = $poolManager->guard($owner)->resource`. The temporary guard can return the connection before the next line.

### Will borrowing wait? {#timeout}

Both `guard()` and `acquire()` raise `BusyException` if no resource becomes available.

| Timeout | Coroutine mode | Synchronous mode |
| --- | --- | --- |
| Omitted, `null`, `0.0` or negative | Try immediately | Try immediately |
| Positive seconds | Wait up to that duration | Try immediately |

### When should I return a resource manually? {#manual-borrowing}

Use `acquire()` when your code already owns the cleanup path. Return the same object once to the same owner and type.

```php
$db = $poolManager->acquire($owner, timeout: 1.0);
try {
    return $db->query($sql);
} finally {
    $poolManager->release($owner, $db);
}
```

### Lifecycle Events {#lifecycle-events}

Events live in `Switon\Pooling\Event`. Filter by `owner` and `type` when several clients share a manager.

| Event | What to measure |
| --- | --- |
| `ResourceAcquiring` | Attempts to borrow from an existing pool |
| `ResourceAcquired` | `elapsed` seconds spent acquiring the resource |
| `ResourceBusy` | Capacity and requested timeout when borrowing failed |
| `ResourceReturned` | Seconds held by the guard, or `null` for manual returns without an explicit duration |
| `ResourceReturnFailed` | Return errors grouped by `pool_full` or `pool_not_found` |

## Configuration {#configuration}

The owning client chooses size and timeout in code. Pool has no separate configuration file.

## Keep in Mind {#keep-in-mind}

- `exists()` checks registration. On a missing pool, `size()` and `isEmpty()` throw `PoolNotFoundException`.
- `size()` reports capacity. `isEmpty()` tells you whether anything is available right now.
- Wait for borrowers to finish before calling `remove($owner, $type)`. Omitting the type removes all pools for that owner.

## Next {#next}

- [Troubleshoot borrowing and returns](faq.md#pool-faq)
- [Understand ownership and resource lifetime](design.md#design-rationale)
