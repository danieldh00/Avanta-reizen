<?php

namespace App\Domains\Monitoring;

use LogicException;

/**
 * All checks of the monitoring, in registration order.
 */
final class MonitorChecks
{
    /** @var array<string, MonitorCheck> */
    private array $checks = [];

    public function add(MonitorCheck $check): self
    {
        if (isset($this->checks[$check->key()])) {
            throw new LogicException("Monitor check {$check->key()} is registered twice.");
        }
        $this->checks[$check->key()] = $check;

        return $this;
    }

    /**
     * @return list<MonitorCheck>
     */
    public function all(): array
    {
        return array_values($this->checks);
    }

    public function label(string $key): string
    {
        return isset($this->checks[$key]) ? $this->checks[$key]->label() : $key;
    }
}
