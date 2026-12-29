<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Supervision;

/**
 * The supervisor side of the bounded, acknowledged private channel.
 *
 * @internal
 */
final class ControlPipe
{
    private string $pending = '';
    private bool $closed = false;
    private bool $broken = false;

    /**
     * @param resource $events
     * @param resource $acks
     */
    public function __construct(
        private readonly mixed $events,
        private readonly mixed $acks,
    ) {
        stream_set_blocking($events, false);
        stream_set_blocking($acks, false);
    }

    /** @return resource|null */
    public function source(): mixed
    {
        return $this->closed || strlen($this->pending) > EpochRecord::SIZE ? null : $this->events;
    }

    public function read(): void
    {
        if ($this->closed || strlen($this->pending) > EpochRecord::SIZE) {
            return;
        }

        $bytes = @fread($this->events, EpochRecord::SIZE + 1 - strlen($this->pending));

        if ($bytes === false) {
            $this->broken = true;
            $this->closed = true;

            return;
        }

        $this->pending .= $bytes;
        $this->closed = feof($this->events);
    }

    public function take(): ?string
    {
        $truncated = $this->closed && $this->pending !== '';

        if (strlen($this->pending) < EpochRecord::SIZE && !$truncated) {
            return null;
        }

        [$record, $this->pending] = [$this->pending, ''];

        return $record;
    }

    public function closed(): bool
    {
        return $this->closed;
    }

    public function broken(): bool
    {
        return $this->broken;
    }

    public function acknowledge(string $record): bool
    {
        $this->read();

        return $this->pending === '' && !$this->closed && @fwrite($this->acks, $record) === strlen($record);
    }
}
