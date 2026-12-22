<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Proof\Codec;

use KaririCode\Serializer\Exception\UnencodableDataException;

/**
 * Serves one client over stdio, one message at a time. Answers leave in the
 * order the messages came, refusals included, because a refusal without an
 * id says which message it is about only by its place. While a tool runs,
 * it can ask whether its request was cancelled, which is when the messages
 * that arrived in the meantime are read.
 */
final class StdioServer implements Channel
{
    /** Messages read ahead of the one being served; more wait in the pipe. */
    public const int MAX_WAITING = 64;

    /** @var list<Request|Failure> */
    private array $waiting = [];

    private int|string|null $serving = null;

    private bool $cancelled = false;

    private bool $abandoned = false;

    public function __construct(
        private readonly Frames $frames,
        private readonly Protocol $protocol,
        private readonly MessageReader $reader = new MessageReader(),
        private readonly MessageWriter $writer = new MessageWriter(),
    ) {}

    /**
     * Returns when the input has ended and every request was answered, or when
     * the client no longer reads.
     */
    public function run(): void
    {
        while (!$this->abandoned && ($message = $this->next()) !== null) {
            $message instanceof Request ? $this->serve($message) : $this->send($message);
        }
    }

    public function isCancelled(): bool
    {
        $this->readAhead();

        return $this->cancelled;
    }

    public function notify(Notification $notification): void
    {
        if (!$this->isCancelled()) {
            $this->send($notification);
        }
    }

    private function serve(Request $request): void
    {
        $this->serving = $request->id;
        $this->cancelled = false;
        $answer = $this->protocol->answer($request, $this);

        if (!$this->isCancelled()) {
            $this->send($answer);
        }

        $this->serving = null;
    }

    /**
     * The next message to answer, after those that already arrived behind it:
     * a cancellation among them can still stop a request from starting.
     */
    private function next(): Request|Failure|null
    {
        $this->readAhead();

        while ($this->waiting === []) {
            $frame = $this->frames->wait();

            if ($frame === null) {
                return null;
            }

            $this->accept($frame);
            $this->readAhead();
        }

        return array_shift($this->waiting);
    }

    private function readAhead(): void
    {
        while (count($this->waiting) < self::MAX_WAITING && ($frame = $this->frames->poll()) !== null) {
            $this->accept($frame);
        }
    }

    private function accept(Frame $frame): void
    {
        $message = $frame->text === null ? Failure::tooLong($this->frames->limit) : $this->reader->read($frame->text);

        match (true) {
            $message instanceof Request, $message instanceof Failure => $this->waiting[] = $message,
            $message instanceof Notification => $this->notice($message),
            default => null,
        };
    }

    /**
     * Takes the one notification that a client of this revision sends. Every
     * other one is ignored, and so is a cancellation of nothing.
     */
    private function notice(Notification $notification): void
    {
        $id = $notification->method === 'notifications/cancelled'
            ? MessageReader::id($notification->params->members['requestId'] ?? null)
            : null;

        if ($id === null) {
            return;
        }

        $this->cancelled = $this->cancelled || $id === $this->serving;
        $this->waiting = array_values(array_filter($this->waiting, static fn(Request|Failure $message): bool => $message->id !== $id));
    }

    private function send(Success|Failure|Notification $message): void
    {
        try {
            $json = $this->writer->write($message);
        } catch (UnencodableDataException $unencodable) {
            error_log($unencodable->getMessage());

            if ($message instanceof Success) {
                $this->send(Failure::internal($message->id));
            }

            return;
        }

        $this->abandoned = !$this->frames->write($json) || $this->abandoned;
    }
}
