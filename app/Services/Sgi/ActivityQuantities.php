<?php

namespace App\Services\Sgi;

use DomainException;

final class ActivityQuantities
{
    private array $operations = [];

    public function __construct(private readonly int $original)
    {
        if ($original < 1) throw new DomainException('Original quantity must be positive.');
    }

    public function record(string $id, string $type, int $quantity, string $reason, array $dependsOn = []): void
    {
        if ($id === '' || isset($this->operations[$id]) || $quantity < 1 || trim($reason) === ''
            || !in_array($type, ['execute', 'expand', 'cancel'], true)) {
            throw new DomainException('Invalid or duplicate operation.');
        }
        foreach ($dependsOn as $dependency) {
            if (!isset($this->operations[$dependency]) || $this->operations[$dependency]['reversed']) {
                throw new DomainException('Missing active dependency.');
            }
        }
        $candidate = $this->operations;
        $candidate[$id] = ['type' => $type, 'quantity' => $quantity, 'reason' => $reason, 'dependencies' => $dependsOn, 'reversed' => false];
        $this->calculate($candidate);
        $this->operations = $candidate;
    }

    public function reverse(string $id, string $reason): void
    {
        if (!isset($this->operations[$id]) || $this->operations[$id]['reversed'] || trim($reason) === '') {
            throw new DomainException('Invalid reversal.');
        }
        foreach ($this->operations as $operation) {
            if (!$operation['reversed'] && in_array($id, $operation['dependencies'], true)) {
                throw new DomainException('Operation has active dependants.');
            }
        }
        $candidate = $this->operations;
        $candidate[$id]['reversed'] = true;
        $candidate[$id]['reversal_reason'] = $reason;
        $this->calculate($candidate);
        $this->operations = $candidate;
    }

    public function totals(): array { return $this->calculate($this->operations); }
    public function history(): array { return $this->operations; }

    private function calculate(array $operations): array
    {
        $authorized = $this->original;
        $executed = $cancelled = 0;
        foreach ($operations as $operation) {
            if ($operation['reversed']) continue;
            $amount = $operation['quantity'];
            if ($operation['type'] === 'expand') {
                if ($amount > PHP_INT_MAX - $authorized) throw new DomainException('Quantity overflow.');
                $authorized += $amount;
            } elseif ($operation['type'] === 'execute') {
                if ($amount > $authorized - $executed - $cancelled) throw new DomainException('Execution exceeds pending scope.');
                $executed += $amount;
            } else {
                if ($amount > $authorized - $executed - $cancelled) throw new DomainException('Cancellation exceeds pending scope.');
                $cancelled += $amount;
            }
        }
        return ['original' => $this->original, 'authorized' => $authorized, 'executed' => $executed,
            'cancelled' => $cancelled, 'pending' => $authorized - $executed - $cancelled];
    }
}
