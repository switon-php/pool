# Design Rationale {#design-rationale}

## Why key pools by object? {#owner-and-type}

A reporting client and a billing client can use the same connection class and the same pool name.
The client object identifies which configuration owns the connections. The type separates roles
such as primary and replica within that client. No application-wide naming convention is needed.

The manager stores owners as weak keys in a `WeakMap`. A pooled connection can still hold a strong
reference to its owner. When retiring a client in a long-running worker, finish outstanding work
and call `remove($owner)` to drop its pools explicitly.

## Why keep a guard beside the resource? {#guard-first-lifecycle}

A query can finish before its caller consumes the last row. The caller chooses that boundary by
keeping the guard until iteration finishes. A function returning a fully materialized array can
let its local guard go as soon as the function returns.

A guard attempts return once. Explicit `close()` exposes return errors. Destruction suppresses them.
The raw object remains accessible for typed APIs, so the caller must stop using it after return.

## Why seed the pool up front? {#runtime-seeding}

The client knows how to build independent resources. The pool only stores and lends them.
An empty pool may already have every resource in use. Creating more on demand would let a burst
of requests exceed the client's intended connection budget.

## Where do events fit? {#observability}

If a `ResourceAcquired` listener throws, the manager tries to return the resource and propagates
the original exception. If the pool has already filled up, the replacement stays in the pool.
By the time `ResourceReturned` runs, another caller may already have borrowed it. Retrying the return
could lend the same connection twice.

## See also {#see-also}

Read the [usage guide](README.md#quick-start) and [FAQ](faq.md#pool-faq).
