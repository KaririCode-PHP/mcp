<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Supervision;

/**
 * Bounded nonblocking opaque data delivery and private control.
 *
 * @internal
 */
final class Line
{
    private bool $closed = false;

    /** @var list<Flow> */
    private array $writable = [];

    public function __construct(
        private readonly Flow $input,
        private readonly Flow $output,
        private readonly Flow $errors,
        private readonly ControlPipe $control,
    ) {}

    /** Read only; the supervisor checks limits before allowing any write. */
    public function move(int $microseconds): void
    {
        $this->writable = [];
        $flows = ['input' => $this->input, 'output' => $this->output, 'errors' => $this->errors];
        $read = array_filter(array_map(static fn(Flow $flow): mixed => $flow->source(), $flows));

        $source = $this->control->source();

        if ($source !== null) {
            $read['control'] = $source;
        }

        $write = array_filter(array_map(static fn(Flow $flow): mixed => $flow->sink(), $flows));
        $except = null;

        if ($read === [] && $write === []) {
            usleep(min(10_000, $microseconds));

            return;
        }

        if ((int) @\stream_select(read: $read, write: $write, except: $except, seconds: intdiv($microseconds, 1_000_000), microseconds: $microseconds % 1_000_000) === 0) {
            return;
        }

        foreach (array_intersect_key($flows, $read) as $flow) {
            $flow->read();
        }

        if (isset($read['control'])) {
            $this->control->read();
        }

        $this->writable = array_values(array_intersect_key($flows, $write));

        if ($this->input->isOver() && !$this->closed) {
            $this->closed = true;
            $this->input->close();
        }
    }

    public function flush(): void
    {
        foreach ($this->writable as $flow) {
            $flow->write();
        }

        $this->writable = [];
    }

    public function control(): ControlPipe
    {
        return $this->control;
    }

    public function inputClosed(): bool
    {
        return $this->closed;
    }

    public function written(): int
    {
        return $this->output->bytes() + $this->errors->bytes();
    }

    public function reset(): void
    {
        $this->output->reset();
        $this->errors->reset();
    }

    public function isBroken(): bool
    {
        return $this->output->isBroken() || $this->errors->isBroken();
    }

    /** Check both output streams for actual nonblocking exhaustion.
     * @phpstan-impure
     */
    public function quiescent(): bool
    {
        foreach ([$this->output, $this->errors] as $flow) {
            if ($flow->source() !== null) {
                $flow->read();
            }
        }

        return !$this->hasPendingOutput();
    }

    /** Whether downstream delivery still holds bytes. */
    public function hasPendingOutput(): bool
    {
        return $this->output->sink() !== null || $this->errors->sink() !== null;
    }

    public function isOver(): bool
    {
        return $this->output->isOver() && $this->errors->isOver();
    }

}
