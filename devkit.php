<?php

declare(strict_types=1);

// Exact versions: every run uses the tools the gates were last verified with (Spec §19.6).
return [
    // The hot paths (Spec §13.4). tools/quality/count-instructions.sh counts them in the PHP build of the baseline.
    'performance' => [
        'benchmarks' => [
            'decode-1k' => ['script' => 'tools/quality/lane-decode.php', 'arguments' => ['1']],
            'decode-16k' => ['script' => 'tools/quality/lane-decode.php', 'arguments' => ['16']],
            'decode-64k' => ['script' => 'tools/quality/lane-decode.php', 'arguments' => ['64']],
            'call-1k' => ['script' => 'tools/quality/lane-call.php', 'arguments' => ['1']],
            'call-16k' => ['script' => 'tools/quality/lane-call.php', 'arguments' => ['16']],
            'call-64k' => ['script' => 'tools/quality/lane-call.php', 'arguments' => ['64']],
        ],
        'modes' => ['opcache', 'jit'],
        'tolerance' => 0.01,
        'instruction_baseline' => 'tools/quality/devkit-instructions.json',
    ],
    'quality_profile' => 'kariricode',
    'root_configs' => true,
    'tools' => [
        'phpunit' => '11.5.56',
        'phpstan' => '2.3.7',
        'phpstan/phpstan-strict-rules' => '2.1.2',
        'phpstan/phpstan-phpunit' => '2.1.4',
        'psalm' => '6.19.1',
        'php-cs-fixer' => '3.95.27',
        'infection/infection' => '0.35.10',
    ],
];
