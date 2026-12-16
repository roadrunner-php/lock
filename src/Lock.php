<?php

declare(strict_types=1);

namespace RoadRunner\Lock;

use RoadRunner\Lock\DTO\V1BETA1\{
    Request, Response
};
use Spiral\Goridge\RPC\Codec\ProtobufCodec;
use Spiral\Goridge\RPC\RPCInterface;

final class Lock implements LockInterface
{
    private RPCInterface $rpc;

    public function __construct(
        RPCInterface $rpc,
        private readonly LockIdGeneratorInterface $identityGenerator = new UuidLockIdGenerator(),
    ) {
        $this->rpc = $rpc->withCodec(new ProtobufCodec());
    }

    /**
     * Lock a resource for exclusive access
     *
     * Locks a resource so that it can be accessed by one process at a time. By default the call is non-blocking:
     * if the resource is already locked, it returns false immediately. Pass a positive $waitTTL to wait for the
     * lock to be released instead.
     *
     * @param non-empty-string $resource The name of the resource to be locked.
     * @param non-empty-string|null $id The lock ID. If not specified, a random UUID will be generated.
     * @param int|float|\DateInterval $ttl The time-to-live of the lock, in seconds. Defaults to 0 (forever).
     * @param int|float|\DateInterval $waitTTL How long to wait for the lock to become free before giving up, in seconds.
     *        Defaults to 0. With 0 the call is effectively non-blocking: the RoadRunner
     *        server caps the acquire window at defaultImmediateTimeout (1ms), so false
     *        is returned almost immediately when the resource is already locked. A
     *        positive value blocks for up to that duration, returning the lock id as
     *        soon as the lock is released, or false on timeout.
     * @return false|non-empty-string Returns lock ID if the lock was acquired successfully, false otherwise.
     *
     * @throws \InvalidArgumentException If ttl is negative.
     */
    #[\Override]
    public function lock(
        string $resource,
        ?string $id = null,
        int|float|\DateInterval $ttl = 0,
        int|float|\DateInterval $waitTTL = 0,
    ): false|string {
        $request = new Request();
        $request->setResource($resource);
        $request->setId($id ??= $this->identityGenerator->generate());
        $request->setTtl($this->convertTimeToMicroseconds($ttl));
        $request->setWait($this->convertTimeToMicroseconds($waitTTL));

        $response = $this->call('lock.Lock', $request);

        return $response->getOk() ? $id : false;
    }

    /**
     * Lock a resource for shared access
     *
     * Locks a resource for shared access, allowing multiple processes to access the resource simultaneously.
     * When a resource is locked for shared access, other processes that attempt to lock the resource for exclusive access
     * will be blocked until all shared locks are released.
     *
     * @param non-empty-string $resource The name of the resource to be locked.
     * @param non-empty-string|null $id The lock ID. If not specified, a random UUID will be generated.
     * @param int|float|\DateInterval $ttl The time-to-live of the lock, in seconds. Defaults to 0 (forever).
     * @param int|float|\DateInterval $waitTTL How long to wait for the lock to become free before giving up, in seconds.
     *        Defaults to 0. With 0 the call is effectively non-blocking: the RoadRunner
     *        server caps the acquire window at defaultImmediateTimeout (1ms), so false
     *        is returned almost immediately when the resource is already locked. A
     *        positive value blocks for up to that duration, returning the lock id as
     *        soon as the lock is released, or false on timeout.
     * @return false|non-empty-string Returns lock ID if the lock was acquired successfully, false otherwise.
     *
     * @throws \InvalidArgumentException If ttl is negative.
     */
    #[\Override]
    public function lockRead(
        string $resource,
        ?string $id = null,
        int|float|\DateInterval $ttl = 0,
        int|float|\DateInterval $waitTTL = 0,
    ): false|string {
        $request = new Request();
        $request->setResource($resource);
        $request->setId($id ??= $this->identityGenerator->generate());
        $request->setTtl($this->convertTimeToMicroseconds($ttl));
        $request->setWait($this->convertTimeToMicroseconds($waitTTL));

        $response = $this->call('lock.LockRead', $request);

        return $response->getOk() ? $id : false;
    }

    /**
     * Release an exclusive lock on a resource
     *
     * Releases an exclusive lock or read lock on a resource that was previously acquired by a call to
     * lock() or lockRead(). The lock can only be released by the process that acquired it.
     *
     * @param non-empty-string $resource The name of the resource to be unlocked.
     * @param non-empty-string $id Lock ID from lock or lockRead method.
     * @return bool Returns true if the lock was released successfully, false otherwise.
     */
    #[\Override]
    public function release(string $resource, string $id): bool
    {
        $request = new Request();
        $request->setResource($resource);
        $request->setId($id);

        $response = $this->call('lock.Release', $request);

        return $response->getOk();
    }

    /**
     * Forcefully release all locks on a resource
     *
     * Releases all locks on a resource, regardless of who acquired the locks. This should only be used
     * as a last resort, for example when a process that acquired a lock crashes and is no longer able to release the
     * lock.
     *
     * @param non-empty-string $resource The name of the resource to be unlocked
     * @return bool Returns true if all locks were released successfully, false otherwise
     */
    #[\Override]
    public function forceRelease(string $resource): bool
    {
        $request = new Request();
        $request->setResource($resource);

        $response = $this->call('lock.ForceRelease', $request);

        return $response->getOk();
    }

    /**
     * Check if a resource is locked
     *
     * Checks if a resource is currently locked and returns information about the lock.
     *
     * @param string $resource The name of the resource to check.
     * @param string|null $id Lock ID from lock or lockRead method.
     * @return bool Returns true if the resource is locked, false otherwise.
     */
    #[\Override]
    public function exists(string $resource, ?string $id = null): bool
    {
        $request = new Request();
        $request->setResource($resource);
        $request->setId($id ?? '*');

        $response = $this->call('lock.Exists', $request);

        return $response->getOk();
    }

    /**
     * Updates the time-to-live (TTL) for the locked resource.
     *
     * @param string $resource The name of the resource to update the TTL for.
     * @param string $id Lock ID from lock or lockRead method.
     * @param int|float|\DateInterval $ttl The new TTL in seconds.
     * @return bool Returns true on success and false on failure.
     *
     * @throws \InvalidArgumentException If ttl is negative.
     */
    #[\Override]
    public function updateTTL(string $resource, string $id, int|float|\DateInterval $ttl): bool
    {
        $request = new Request();
        $request->setResource($resource);
        $request->setId($id);
        $request->setTtl($this->convertTimeToMicroseconds($ttl));

        $response = $this->call('lock.UpdateTTL', $request);

        return $response->getOk();
    }

    private function convertTimeToMicroseconds(int|float|\DateInterval $ttl): int
    {
        if ($ttl instanceof \DateInterval) {
            // A difference of two dates knows its exact number of days, but add() would use its months
            $days = $ttl->days;
            if (\is_int($days)) {
                $ttl = clone $ttl;
                [$ttl->y, $ttl->m, $ttl->d] = [0, 0, $days];
            }

            // Other months and years are counted from the Unix epoch, so P1M is always 31 days.
            // `Uu` is the number of microseconds since the epoch.
            $microseconds = (int) (new \DateTimeImmutable('@0'))->add($ttl)->format('Uu');
            \assert($microseconds >= 0, 'TTL must be positive');

            return $microseconds;
        }

        \assert($ttl >= 0, 'TTL must be positive');

        return (int) \round((float) $ttl * 1_000_000.0);
    }

    /**
     * Make an RPC call to the RoadRunner server.
     *
     * @param non-empty-string $method
     */
    private function call(string $method, Request $request): Response
    {
        $response = $this->rpc->call($method, $request, Response::class);
        \assert($response instanceof Response);

        return $response;
    }
}
