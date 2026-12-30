<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Codec;

use KaririCode\Mcp\Core\Supervision\EpochRecord;
use KaririCode\Mcp\Exception\SupervisionException;

/**
 * Private acknowledged boundaries, not part of the MCP protocol.
 *
 * @internal
 */
final class Pulse
{
    public const string VARIABLE = 'KARIRICODE_MCP_PULSE';
    public const string ACK = 'KARIRICODE_MCP_ACK';
    public const string LIMIT = 'KARIRICODE_MCP_ACK_MILLISECONDS';

    private int $epoch = 0;
    private bool $started = false;
    private bool $active = false;

    /** @param resource|null $stream
     *  @param resource|null $ack
     */
    public function __construct(
        private readonly mixed $stream = null,
        private readonly mixed $ack = null,
        private readonly int $milliseconds = 1_000,
    ) {
        if ($stream !== null && $ack !== null) {
            stream_set_blocking($stream, false);
            stream_set_blocking($ack, false);
        }
    }

    public static function toSupervisor(): self
    {
        $number = getenv(self::VARIABLE);

        $ack = getenv(self::ACK);
        $advertisedLimit = getenv(self::LIMIT);

        if ($number === false && $ack === false && $advertisedLimit === false) {
            return new self();
        }

        if ($number !== '3' || $ack !== '4') {
            throw SupervisionException::invalidControl();
        }

        $limit = self::acknowledgementLimit($advertisedLimit);
        $events = @fopen('php://fd/3', 'wb');
        $answers = @fopen('php://fd/4', 'rb');

        if ($events === false || $answers === false) {
            throw SupervisionException::invalidControl();
        }

        return new self(stream: $events, ack: $answers, milliseconds: $limit);
    }

    private static function acknowledgementLimit(string|false $advertised): int
    {
        $limit = filter_var($advertised, FILTER_VALIDATE_INT);

        return $limit !== false && $limit >= 1 && $limit <= 86_400_000
            ? $limit
            : throw SupervisionException::invalidControl();
    }

    public function isWatched(): bool
    {
        return $this->stream !== null && $this->ack !== null;
    }

    public function busy(): void
    {
        if ($this->stream === null && $this->ack === null) {
            return;
        }

        if (!$this->started || $this->active || $this->epoch === EpochRecord::MAX) {
            throw SupervisionException::invalidControl();
        }

        ++$this->epoch;
        $this->exchange('B', 'b');
        $this->active = true;
    }

    public function idle(): void
    {
        if (!$this->started) {
            $this->exchange('H', 'h');
            $this->started = true;

            return;
        }

        if ($this->active) {
            $this->exchange('E', 'e');
            $this->active = false;
        }
    }

    private function exchange(string $event, string $answer): void
    {
        if ($this->stream === null && $this->ack === null) {
            return;
        }

        $events = $this->stream;
        $acks = $this->ack;

        if ($events === null || $acks === null) {
            throw SupervisionException::invalidControl();
        }

        $deadline = hrtime(true) + $this->milliseconds * 1_000_000;
        $record = EpochRecord::of($event, $this->epoch);
        $this->send(stream: $events, record: $record, deadline: $deadline);

        if ($this->receive($acks, $deadline) !== EpochRecord::of($answer, $this->epoch) || @fread($acks, 1) !== '') {
            throw SupervisionException::invalidControl();
        }
    }

    /** @param resource $stream */
    private function send(mixed $stream, string $record, int $deadline): void
    {
        while ($record !== '') {
            $this->ready(stream: $stream, reading: false, deadline: $deadline);
            $count = @fwrite($stream, $record);

            if ($count === false) {
                throw SupervisionException::invalidControl();
            }

            $record = substr($record, $count);
        }
    }

    /** @param resource $stream */
    private function receive(mixed $stream, int $deadline): string
    {
        $record = '';

        while (strlen($record) < EpochRecord::SIZE) {
            $this->ready(stream: $stream, reading: true, deadline: $deadline);
            $bytes = @fread($stream, EpochRecord::SIZE - strlen($record));

            $ended = $bytes === '' && feof($stream);

            if ($bytes === false || $ended) {
                throw SupervisionException::invalidControl();
            }

            $record .= $bytes;
        }

        return $record;
    }

    /** @param resource $stream */
    private function ready(mixed $stream, bool $reading, int $deadline): void
    {
        $left = $deadline - hrtime(true);

        if ($left <= 0) {
            throw SupervisionException::invalidControl();
        }

        $read = $reading ? [$stream] : [];
        $write = $reading ? [] : [$stream];
        $except = null;
        $micros = intdiv($left, 1_000);

        if (@\stream_select(read: $read, write: $write, except: $except, seconds: intdiv($micros, 1_000_000), microseconds: $micros % 1_000_000) !== 1) {
            throw SupervisionException::invalidControl();
        }
    }
}
