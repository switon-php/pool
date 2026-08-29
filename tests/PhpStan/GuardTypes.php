<?php

declare(strict_types=1);

namespace Switon\Pooling\Tests\PhpStan;

use Switon\Core\OwnerAwareInterface;
use Switon\Pooling\PoolManagerInterface;

use function PHPStan\Testing\assertType;

final class Client
{
}

/** @extends OwnerAwareInterface<Client> */
interface Connection extends OwnerAwareInterface
{
    public function read(int $id): string;

    public function close(): bool;
}

/** @param PoolManagerInterface<Client, Connection> $pool */
function checkGuard(PoolManagerInterface $pool, Client $client): void
{
    $guard = $pool->guard($client);
    assertType(Client::class, $guard->parent);
    assertType(Connection::class, $guard->resource);
    assertType('string', $guard->read(id: 1));
    assertType('bool', $guard->resource->close());
    assertType('float', $guard->getElapsed());
    assertType('Closure(): void', $guard->close(...));
}
