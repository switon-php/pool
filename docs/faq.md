# Pool FAQ {#pool-faq}

## Borrowing {#borrowing}

### Why am I getting `BusyException` with a pool size of four? {#busy-exception}

`size()` is total capacity, including borrowed resources, so a pool of four is busy when all
four are borrowed. Check that the pool was seeded and that callers release guards before
unrelated work. Compare `ResourceAcquired::$elapsed` (wait time) with
`ResourceReturned::$elapsed` (hold time). A slow query or a guard kept in a service property
can keep other callers waiting. See [timeout behavior](README.md#timeout).

### Why is the same connection in use twice? {#guard-return}

Keep the guard in a local variable. Extracting only `->resource` from a temporary guard can
return the connection immediately. If distinct objects share one underlying socket, check
how the resource handles [cloning](README.md#capacity).

## Returning and replacing resources {#returns}

### Why does returning a connection raise `FullException`? {#size-meaning}

Check for a manual `release()` alongside a guard, or an `add()` while connections were borrowed.
Both can fill a slot needed by a returning borrower. Pick [one return path](README.md#manual-borrowing).

### Why does `isEmpty()` throw? {#isempty-throws}

The owner and type have no registered pool. Check `exists($owner, $type)` and confirm that setup
and borrowing use the same client instance.

### Can I replace a pool while a guard is open? {#remove-while-borrowed}

Finish the borrow first. After removal, explicit `close()` can raise `PoolNotFoundException`.
If you recreate the pool under the same key, an old connection can be returned to the new pool.
