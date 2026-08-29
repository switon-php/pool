# Switon Pool Package

[![Pool CI](https://img.shields.io/github/actions/workflow/status/switon-php/pool/ci.yml?branch=main&label=Pool%20CI)](https://github.com/switon-php/pool/actions/workflows/ci.yml) [![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777BB4)](https://www.php.net/)

Two database clients can both call their pool `readonly` without sharing a single connection.
Switon Pool uses the client object and the pool type to choose where to borrow and where to return.

## Highlights

- Use one client object for multiple roles such as primary and replica.
- Return a connection automatically on function exit or explicitly before slower work.
- Measure how long callers wait and how long they keep a resource separately.

## Installation

```bash
composer require switon/pool
```

## Quick Start

With an injected pool manager and one owner-aware connection, borrow the only connection
and see when it becomes available again.

```php
use Switon\Core\OwnerAwareInterface;
use Switon\Pooling\PoolManagerInterface;

function demo(PoolManagerInterface $poolManager, OwnerAwareInterface $connection): void
{
    $owner = $connection->getOwner();
    $poolManager->add($owner, $connection, type: 'readonly');

    $guard = $poolManager->guard($owner, type: 'readonly');
    var_dump($poolManager->isEmpty($owner, 'readonly')); // true

    $guard->close();
    var_dump($poolManager->isEmpty($owner, 'readonly')); // false
}
```

## Documentation

- [Usage guide](docs/README.md) — How do I seed four connections and set a timeout?
- [Design rationale](docs/design.md) — Why keep the guard alive while reading rows?
- [FAQ](docs/faq.md) — Why is the pool busy even when its size looks right?

## License

MIT.
