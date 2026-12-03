<?php
/**
 * Atelier by GallusTech - FEAT-31 (Sous-lot 31.3): Reproducible Copilot Cost Benchmark Suite
 *
 * Measures token distribution (input / cached / output / thought) and estimated USD cost
 * across 4 reproducible agentic scenarios, comparing:
 *   - Naive O(N^2) baseline (full history replay, verbose tool outputs, uncached prefix, high thinking on Pro)
 *   - FEAT-31 optimized architecture (Context Caching, bounded tool outputs, compaction, Flash-Lite aux routing,
 *     calibrated thinking budget, Flex Eco mode & identical-error circuit breaker).
 *
 * Run via CLI: `php tests/benchmarks/copilot_cost_bench.php`
 */

$root = dirname(dirname(__DIR__));
require_once $root . '/system/boot/bootstrap.php';

use Atelier\Kernel\AI\LlmPricingCatalog;

$scenarios = [
    [
        'name' => '1. Tâche courte (1 tour simple)',
        'naive' => [
            'model' => 'gemini-2.5-pro',
            'eco'   => 'standard',
            'calls' => [
                ['input_tokens' => 4200, 'cached_tokens' => 0, 'output_tokens' => 320, 'thought_tokens' => 1400]
            ]
        ],
        'optimized' => [
            'model' => 'gemini-2.5-flash',
            'eco'   => 'standard',
            'calls' => [
                ['input_tokens' => 3800, 'cached_tokens' => 2800, 'output_tokens' => 220, 'thought_tokens' => 350]
            ]
        ]
    ],
    [
        'name' => '2. Session multi-outils moyenne (8 tours)',
        'naive' => [
            'model' => 'gemini-2.5-pro',
            'eco'   => 'standard',
            'calls' => array_map(fn($i) => [
                'input_tokens'   => 6000 + ($i * 7500),
                'cached_tokens'  => 0,
                'output_tokens'  => 450,
                'thought_tokens' => 2200
            ], range(0, 7))
        ],
        'optimized' => [
            'model' => 'gemini-2.5-pro',
            'eco'   => 'flex',
            'calls' => array_map(fn($i) => [
                'input_tokens'   => 6000 + ($i * 2200),
                'cached_tokens'  => $i === 0 ? 0 : (5500 + (($i - 1) * 2000)),
                'output_tokens'  => 300,
                'thought_tokens' => 800
            ], range(0, 7))
        ]
    ],
    [
        'name' => '3. Gros refactoring / analyse longue (16 tours, risque >200k)',
        'naive' => [
            'model' => 'gemini-2.5-pro',
            'eco'   => 'standard',
            'calls' => array_map(fn($i) => [
                'input_tokens'   => 25000 + ($i * 15000), // crosses 200k cliff at turn 12!
                'cached_tokens'  => 0,
                'output_tokens'  => 900,
                'thought_tokens' => 3800
            ], range(0, 15))
        ],
        'optimized' => [
            'model' => 'gemini-2.5-pro',
            'eco'   => 'flex',
            // Compaction keeps context < 55k + 85% prefix cache + Flash-Lite compaction overhead included
            'calls' => array_merge(
                array_map(fn($i) => [
                    'input_tokens'   => 12000 + (($i % 6) * 4500),
                    'cached_tokens'  => ($i % 6 === 0) ? 0 : (10000 + ((($i % 6) - 1) * 4000)),
                    'output_tokens'  => 450,
                    'thought_tokens' => 1100
                ], range(0, 15)),
                [
                    // 2 auxiliary Flash-Lite compaction calls
                    ['model_override' => 'gemini-2.5-flash-lite', 'input_tokens' => 36000, 'cached_tokens' => 0, 'output_tokens' => 400, 'thought_tokens' => 0],
                    ['model_override' => 'gemini-2.5-flash-lite', 'input_tokens' => 36000, 'cached_tokens' => 0, 'output_tokens' => 400, 'thought_tokens' => 0]
                ]
            )
        ]
    ],
    [
        'name' => '4. Boucle d\'erreur outil (naïf 15 tours vs coupe-circuit à 3 erreurs)',
        'naive' => [
            'model' => 'gemini-2.5-pro',
            'eco'   => 'standard',
            'calls' => array_map(fn($i) => [
                'input_tokens'   => 10000 + ($i * 2500),
                'cached_tokens'  => 0,
                'output_tokens'  => 300,
                'thought_tokens' => 2500
            ], range(0, 14))
        ],
        'optimized' => [
            'model' => 'gemini-2.5-pro',
            'eco'   => 'standard',
            'calls' => array_map(fn($i) => [
                'input_tokens'   => 10000 + ($i * 1500),
                'cached_tokens'  => $i === 0 ? 0 : 9000,
                'output_tokens'  => 220,
                'thought_tokens' => 900
            ], range(0, 2))
        ]
    ]
];

$aggregate = static function (array $run): array {
    $totIn = 0; $totCached = 0; $totOut = 0; $totThought = 0; $totUsd = 0.0; $longHits = 0;
    foreach ($run['calls'] as $c) {
        $mdl = (string)($c['model_override'] ?? $run['model']);
        $est = LlmPricingCatalog::estimateCost('gemini', $mdl, $c, $run['eco']);
        $totIn += (int)$c['input_tokens'];
        $totCached += (int)$c['cached_tokens'];
        $totOut += (int)$c['output_tokens'];
        $totThought += (int)$c['thought_tokens'];
        $totUsd += (float)$est['cost_usd'];
        if (!empty($est['long_context_tier'])) $longHits++;
    }
    return [
        'input'      => $totIn,
        'cached'     => $totCached,
        'output'     => $totOut,
        'thought'    => $totThought,
        'cost_usd'   => round($totUsd, 4),
        'long_hits'  => $longHits
    ];
};

echo "====================================================================================\n";
echo " Atelier Compagnon BYOK FinOps — Suite de Benchmarks de Coût (FEAT-31)\n";
echo "====================================================================================\n";
foreach ($scenarios as $sc) {
    $n = $aggregate($sc['naive']);
    $o = $aggregate($sc['optimized']);
    $savingsPct = $n['cost_usd'] > 0 ? round((1.0 - ($o['cost_usd'] / $n['cost_usd'])) * 100, 1) : 0.0;
    echo "\n▶ {$sc['name']}\n";
    echo sprintf(
        "  Naïf      : %7dk in (%6dk cache) | %5dk out (%5dk think) | >200k=%d | $%.4f\n",
        (int)round($n['input'] / 1000), (int)round($n['cached'] / 1000),
        (int)round($n['output'] / 1000), (int)round($n['thought'] / 1000),
        $n['long_hits'], $n['cost_usd']
    );
    echo sprintf(
        "  Optimisé  : %7dk in (%6dk cache) | %5dk out (%5dk think) | >200k=%d | $%.4f  (-%.1f%%)\n",
        (int)round($o['input'] / 1000), (int)round($o['cached'] / 1000),
        (int)round($o['output'] / 1000), (int)round($o['thought'] / 1000),
        $o['long_hits'], $o['cost_usd'], $savingsPct
    );
}
echo "\n====================================================================================\n";
