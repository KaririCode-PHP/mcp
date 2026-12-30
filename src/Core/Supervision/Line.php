<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Supervision;

use KaririCode\Mcp\Enum\SupervisedEnd;

/**
 * Bounded nonblocking opaque data delivery and private control.
 *
 * @internal
 */
final class Line
{
    /** How long the last bytes of a server wait for a reader that takes none: 1 s. */
    private const int PATIENCE = 1_000_000_000;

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
        return self::exhausted([$this->output, $this->errors]);
    }

    /**
     * Delivers what the server wrote before its end: to the log always, and to
     * the client when the server ended by itself. Nothing over the limit of
     * bytes goes on.
     */
    public function finish(SupervisedEnd $end, int $limit): void
    {
        $flows = $end === SupervisedEnd::Crashed ? [$this->output, $this->errors] : [$this->errors];
        $until = hrtime(true) + self::PATIENCE;

        while (!self::exhausted($flows) && $this->written() <= $limit && hrtime(true) < $until) {
            self::deliver($flows);
        }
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

    /**
     * Reads what there is room for, and says whether nothing waits.
     *
     * @param list<Flow> $flows
     *
     * @phpstan-impure
     */
    private static function exhausted(array $flows): bool
    {
        foreach ($flows as $flow) {
            if ($flow->source() !== null) {
                $flow->read();
            }
        }

        return array_filter($flows, static fn(Flow $flow): bool => $flow->sink() !== null) === [];
    }

    /** @param list<Flow> $flows */
    private static function deliver(array $flows): void
    {
        $write = array_filter(array_map(static fn(Flow $flow): mixed => $flow->sink(), $flows));
        [$read, $except] = [null, null];

        if ((int) @\stream_select(read: $read, write: $write, except: $except, seconds: 0, microseconds: 10_000) > 0) {
            foreach (array_intersect_key($flows, $write) as $flow) {
                $flow->write();
            }
        }
    }
}
