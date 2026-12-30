<?php

declare(strict_types=1);

// PER Coding Style (Spec §25). The programs in proof/ are not checked: they are no part of the package.
return (new PhpCsFixer\Config())
    ->setRiskyAllowed(false)
    ->setRules([
        '@PER-CS3x0' => true,
    ])
    ->setFinder(
        PhpCsFixer\Finder::create()
            ->in([__DIR__ . '/src', __DIR__ . '/tests', __DIR__ . '/tools'])
            ->append([__DIR__ . '/bin/mcp-supervise']),
    );
