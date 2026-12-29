<?php

declare(strict_types=1);

// PER Coding Style (Spec §25). The proof of slice M0 has a style check of its own.
return (new PhpCsFixer\Config())
    ->setRiskyAllowed(false)
    ->setRules([
        '@PER-CS3x0' => true,
    ])
    ->setFinder(
        PhpCsFixer\Finder::create()
            ->in([__DIR__ . '/src', __DIR__ . '/tests', __DIR__ . '/tools']),
    );
