<?php

namespace Buchs\Maintenance\Tests\Support;

use Buchs\Plugin\Task\Buchsmaintenance\Domain\Observation;
use Buchs\Plugin\Task\Buchsmaintenance\Service\StateStoreInterface;

final class InMemoryStateStore implements StateStoreInterface
{
    /** @var array<int, Observation> */
    public array $observations = [];

    /** @var array<string, string> */
    public array $values = [];

    public ?string $lockToken = null;
    public ?\DateTimeImmutable $lockUntil = null;
    private int $nextId = 1;

    public function acquireLock(string $token, \DateTimeImmutable $until, \DateTimeImmutable $now): bool
    {
        if ($this->lockToken !== null && $this->lockUntil !== null && $this->lockUntil > $now) {
            return false;
        }

        $this->lockToken = $token;
        $this->lockUntil = $until;

        return true;
    }

    public function releaseLock(string $token): void
    {
        if ($this->lockToken === $token) {
            $this->lockToken = null;
            $this->lockUntil = null;
        }
    }

    public function getObservations(bool $includeResolved = false): array
    {
        return array_values(array_filter(
            array_map(static fn (Observation $o) => clone $o, $this->observations),
            static fn (Observation $o) => $includeResolved || $o->resolvedAt === null
        ));
    }

    public function saveObservation(Observation $observation): void
    {
        if ($observation->id === null) {
            foreach ($this->observations as $existing) {
                if ($existing->key() === $observation->key()) {
                    throw new \LogicException('Unique key violation: ' . $observation->key());
                }
            }

            $observation->id = $this->nextId++;
        }

        $this->observations[$observation->id] = clone $observation;
    }

    public function resolveMissing(array $seenKeys, \DateTimeImmutable $now): int
    {
        $count = 0;

        foreach ($this->observations as $obs) {
            if ($obs->resolvedAt === null && !\in_array($obs->key(), $seenKeys, true)) {
                $obs->resolvedAt = $now;
                $count++;
            }
        }

        return $count;
    }

    public function prune(\DateTimeImmutable $before): int
    {
        $count = 0;

        foreach ($this->observations as $id => $obs) {
            if ($obs->resolvedAt !== null && $obs->resolvedAt < $before) {
                unset($this->observations[$id]);
                $count++;
            }
        }

        return $count;
    }

    public function get(string $name): ?string
    {
        $value = $this->values[$name] ?? null;

        return $value === '' ? null : $value;
    }

    public function set(string $name, ?string $value): void
    {
        $this->values[$name] = $value ?? '';
    }

    public function find(string $identity, string $target): ?Observation
    {
        foreach ($this->observations as $obs) {
            if ($obs->identity === $identity && $obs->targetVersion === $target) {
                return $obs;
            }
        }

        return null;
    }
}
