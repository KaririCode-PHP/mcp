<?php

declare(strict_types=1);

// Reads the JSON files named on standard input, one per line, and writes each
// one back as the codec would. check.py compares the two.

use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\Core\StrictJsonReader;

require __DIR__ . '/vendor/autoload.php';

while (is_string($line = fgets(STDIN))) {
    $file = json_decode($line, flags: JSON_THROW_ON_ERROR);
    $json = is_string($file) ? file_get_contents($file) : false;

    echo $json === false ? 'unreadable' : CanonicalJson::of(StrictJsonReader::read($json)), "\n";
}
