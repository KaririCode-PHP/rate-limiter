<?php

declare(strict_types=1);

// KaririCode Devkit (kcode) installs the toolchain into .kcode/ and runs it
// with the configs committed at the root (ADR-008). Versions are exact, so
// every run uses the toolchain the gates were last verified with (§32).
// kariricode/http is not a tool: the middleware tests need a PSR-7 and PSR-17
// implementation that shares psr/http-message and psr/http-factory with the
// runtime, so it stays in require-dev and resolves in the same tree.
return [
    // An API checks a quota for every request it serves: the lanes count the
    // instructions of RateLimiter::attempt() and of the PSR-15 middleware, and
    // `composer perf-cachegrind` fails when one grows more than 1% (§13.4,
    // E-078; ADR-010).
    'performance' => [
        'benchmarks' => [
            'rate-limiter-attempt' => ['script' => 'tools/quality/lane-attempt.php'],
            'rate-limiter-middleware' => ['script' => 'tools/quality/lane-middleware.php'],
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
        'psalm' => '6.19.1',
        'php-cs-fixer' => '3.95.27',
        'infection/infection' => '0.35.5',
        'tomasvotruba/cognitive-complexity' => '1.2.0',
    ],
];
