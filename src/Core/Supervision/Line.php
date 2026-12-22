<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Supervision;

/**
 * The streams between a client, a server and the log of the host, with the
 * pulse of the server beside them.
 *
 * Preconditions: none.
 *
 * Thread-safety: belongs to one supervisor.
 *
 * Side effects: moves bytes; closes the input of the server when the client
 * closed its own.
 *
 * Example:
 *
 *     $line->move(10_000);   // passes on what is there, or waits 10 ms for it
 *
 * References: ADR-006.
 *
 * @internal
 */
final class Line
{
    private string $states = '';

    private bool $closed = false;

    /**
     * @param resource $pulse
     */
    public function __construct(
        private readonly Flow $input,
        private readonly Flow $output,
        private readonly Flow $errors,
        private readonly mixed $pulse,
    ) {
        stream_set_blocking($pulse, false);
    }

    /**
     * Waits for the first stream that is ready, and no longer than this.
     */
    public function move(int $microseconds): void
    {
        $flows = ['input' => $this->input, 'output' => $this->output, 'errors' => $this->errors];
        $read = ['pulse' => $this->pulse, ...array_filter(array_map(static fn(Flow $flow): mixed => $flow->source(), $flows))];
        $write = array_filter(array_map(static fn(Flow $flow): mixed => $flow->sink(), $flows));
        $except = null;

        if ((int) @stream_select(read: $read, write: $write, except: $except, seconds: 0, microseconds: $microseconds) === 0) {
            return;
        }

        foreach (array_intersect_key($flows, $read) as $flow) {
            $flow->read();
        }

        foreach (array_intersect_key($flows, $write) as $flow) {
            $flow->write();
        }

        $this->states .= (string) fread($this->pulse, 8_192);

        if ($this->input->isOver() && !$this->closed) {
            $this->closed = true;
            $this->input->close();
        }
    }

    /** What the server said with its pulse since the last time. */
    public function pulse(): string
    {
        [$states, $this->states] = [$this->states, ''];

        return $states;
    }

    /** The bytes that the server wrote since the last reset(), to the client and to the log. */
    public function written(): int
    {
        return $this->output->bytes() + $this->errors->bytes();
    }

    public function reset(): void
    {
        $this->output->reset();
        $this->errors->reset();
    }

    /** Whether the client no longer reads. */
    public function isBroken(): bool
    {
        return $this->output->isBroken();
    }

    /**
     * Passes on what a server that is over left in its streams, for no longer
     * than this.
     */
    public function drain(int $milliseconds): void
    {
        $end = hrtime(true) + $milliseconds * 1_000_000;

        while (!$this->isBroken() && !($this->output->isOver() && $this->errors->isOver()) && hrtime(true) < $end) {
            $this->move(10_000);
        }
    }
}
