<?php

declare(strict_types=1);

// Some mutants answer without end. They are to stop at 64 MiB, and not at a full disk.
posix_setrlimit(POSIX_RLIMIT_FSIZE, 67_108_864, 67_108_864);

require __DIR__ . '/../vendor/autoload.php';
