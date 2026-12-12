<?php

namespace App\Domains\Retention;

use LogicException;

/**
 * All retention rules of the application, in registration order. A key may exist only once.
 */
final class RetentionRules
{
    /** @var array<string, RetentionRule> */
    private array $rules = [];

    public function add(RetentionRule $rule): self
    {
        if (isset($this->rules[$rule->key()])) {
            throw new LogicException("Retention rule {$rule->key()} is registered twice.");
        }
        $this->rules[$rule->key()] = $rule;

        return $this;
    }

    /**
     * @return list<RetentionRule>
     */
    public function all(): array
    {
        return array_values($this->rules);
    }
}
