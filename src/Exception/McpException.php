<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Contract\Exception\ExceptionInterface;

/**
 * Every failure of this package, for a caller that handles them alike.
 *
 * Preconditions: none.
 *
 * Thread-safety: a marker.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try { $server->serve($wire); } catch (McpException $failure) { … }
 *
 * References: KaririCode Specification 4.9.0 §8.4.
 *
 * @api
 */
interface McpException extends ExceptionInterface {}
