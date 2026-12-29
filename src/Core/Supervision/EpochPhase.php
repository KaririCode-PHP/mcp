<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Supervision;

/**
 * Private supervisor control-channel lifecycle.
 *
 * @internal
 */
enum EpochPhase
{
    case Startup;
    case Starting;
    case Idle;
    case Beginning;
    case Active;
    case Ending;
    case Closed;
}
