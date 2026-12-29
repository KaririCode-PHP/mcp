<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Supervision;

/**
 * A single outstanding request, with acknowledgments coupled to drained output.
 *
 * @internal
 */
final class EpochBoundary
{
    private EpochPhase $state = EpochPhase::Startup;
    private string $pending = '';
    private int $epoch = 0;

    public function accept(string $record): bool
    {
        if ($this->pending !== '') {
            return false;
        }

        return match (true) {
            $this->state === EpochPhase::Startup && $record === EpochRecord::of('H', 0) => $this->begin(EpochPhase::Starting, 'h'),
            $this->state === EpochPhase::Idle && $this->epoch < EpochRecord::MAX && $record === EpochRecord::of('B', $this->epoch + 1) => $this->beginNext(),
            $this->state === EpochPhase::Active && $record === EpochRecord::of('E', $this->epoch) => $this->begin(EpochPhase::Ending, 'e'),
            default => false,
        };
    }

    public function pending(): string
    {
        return $this->pending;
    }

    public function close(): bool
    {
        if (!$this->isIdle() && !$this->isClosed()) {
            return false;
        }

        $this->state = EpochPhase::Closed;

        return true;
    }

    public function isClosed(): bool
    {
        return $this->state === EpochPhase::Closed;
    }

    public function isIdle(): bool
    {
        return $this->state === EpochPhase::Idle;
    }

    public function acknowledged(): void
    {
        if ($this->pending === '') {
            return;
        }

        $this->state = $this->state === EpochPhase::Beginning ? EpochPhase::Active : EpochPhase::Idle;
        $this->pending = '';
    }

    private function beginNext(): bool
    {
        ++$this->epoch;

        return $this->begin(EpochPhase::Beginning, 'b');
    }

    private function begin(EpochPhase $state, string $kind): bool
    {
        $this->state = $state;
        $this->pending = EpochRecord::of($kind, $this->epoch);

        return true;
    }
}
