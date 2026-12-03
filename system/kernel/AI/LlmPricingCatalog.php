<?php
/**
 * Atelier by GallusTech - FEAT-31 (Sous-lot 31.1): Local LLM Pricing & Cost Estimator
 *
 * Maintains a local, zero-network per-1M-token USD pricing table across supported BYOK providers
 * (Google Gemini, Anthropic Claude, OpenAI, Mistral, OpenRouter prefixes, and local Ollama = $0)
 * with explicit support for:
 *  - Thinking / reasoning tokens billed at output rate (3x–8x input rate)
 *  - Long-context input threshold (> 200,000 tokens tier cliff on Pro / flagship models)
 *  - Context Caching discount on cached input tokens (-75% to -90%)
 *  - Eco mode (Flex / Batch) 50% discount estimate
 */

namespace Atelier\Kernel\AI;

class LlmPricingCatalog {

    public const LONG_CONTEXT_THRESHOLD = 200000;
    public const LONG_CONTEXT_WARNING_RATIO = 0.80; // warn at 160,000 tokens

    /**
     * Ordered prefix/pattern rules (USD per 1,000,000 tokens).
     * More specific patterns MUST appear before broader family prefixes.
     */
    private const PRICING_RULES = [
        // Google Gemini 2.5 / 3.x / 2.0
        [
            'match'          => 'gemini-2.5-flash-lite',
            'label'          => 'Gemini 2.5 Flash-Lite',
            'input'          => 0.10,
            'input_gt_200k'  => 0.10,
            'cached_input'   => 0.01,
            'output'         => 0.40,
            'output_gt_200k' => 0.40
        ],
        [
            'match'          => 'gemini-3.1-flash-lite',
            'label'          => 'Gemini 3.1 Flash-Lite',
            'input'          => 0.10,
            'input_gt_200k'  => 0.10,
            'cached_input'   => 0.01,
            'output'         => 0.40,
            'output_gt_200k' => 0.40
        ],
        [
            'match'          => 'gemini-2.5-flash',
            'label'          => 'Gemini 2.5 Flash',
            'input'          => 0.30,
            'input_gt_200k'  => 0.30,
            'cached_input'   => 0.03,
            'output'         => 2.50,
            'output_gt_200k' => 2.50
        ],
        [
            'match'          => 'gemini-2.5-pro',
            'label'          => 'Gemini 2.5 Pro',
            'input'          => 1.25,
            'input_gt_200k'  => 2.50,
            'cached_input'   => 0.125,
            'output'         => 10.00,
            'output_gt_200k' => 15.00
        ],
        [
            'match'          => 'gemini-3-pro',
            'label'          => 'Gemini 3 Pro',
            'input'          => 2.00,
            'input_gt_200k'  => 4.00,
            'cached_input'   => 0.20,
            'output'         => 12.00,
            'output_gt_200k' => 18.00
        ],
        [
            'match'          => 'gemini-3-flash',
            'label'          => 'Gemini 3 Flash',
            'input'          => 0.50,
            'input_gt_200k'  => 0.50,
            'cached_input'   => 0.05,
            'output'         => 3.00,
            'output_gt_200k' => 3.00
        ],
        [
            'match'          => 'gemini-2.0-flash-lite',
            'label'          => 'Gemini 2.0 Flash-Lite',
            'input'          => 0.075,
            'input_gt_200k'  => 0.075,
            'cached_input'   => 0.01875,
            'output'         => 0.30,
            'output_gt_200k' => 0.30
        ],
        [
            'match'          => 'gemini-2.0-flash',
            'label'          => 'Gemini 2.0 Flash',
            'input'          => 0.10,
            'input_gt_200k'  => 0.10,
            'cached_input'   => 0.025,
            'output'         => 0.40,
            'output_gt_200k' => 0.40
        ],
        // Anthropic Claude
        [
            'match'          => 'claude-opus-4',
            'label'          => 'Claude Opus 4',
            'input'          => 15.00,
            'input_gt_200k'  => 30.00,
            'cached_input'   => 1.50,
            'output'         => 75.00,
            'output_gt_200k' => 112.50
        ],
        [
            'match'          => 'claude-sonnet-4',
            'label'          => 'Claude Sonnet 4',
            'input'          => 3.00,
            'input_gt_200k'  => 6.00,
            'cached_input'   => 0.30,
            'output'         => 15.00,
            'output_gt_200k' => 22.50
        ],
        [
            'match'          => 'claude-3-7-sonnet',
            'label'          => 'Claude 3.7 Sonnet',
            'input'          => 3.00,
            'input_gt_200k'  => 6.00,
            'cached_input'   => 0.30,
            'output'         => 15.00,
            'output_gt_200k' => 22.50
        ],
        [
            'match'          => 'claude-3-5-haiku',
            'label'          => 'Claude 3.5 Haiku',
            'input'          => 0.80,
            'input_gt_200k'  => 0.80,
            'cached_input'   => 0.08,
            'output'         => 4.00,
            'output_gt_200k' => 4.00
        ],
        // OpenAI
        [
            'match'          => 'gpt-4o-mini',
            'label'          => 'GPT-4o mini',
            'input'          => 0.15,
            'input_gt_200k'  => 0.15,
            'cached_input'   => 0.075,
            'output'         => 0.60,
            'output_gt_200k' => 0.60
        ],
        [
            'match'          => 'gpt-4o',
            'label'          => 'GPT-4o',
            'input'          => 2.50,
            'input_gt_200k'  => 2.50,
            'cached_input'   => 1.25,
            'output'         => 10.00,
            'output_gt_200k' => 10.00
        ],
        [
            'match'          => 'gpt-4.1-nano',
            'label'          => 'GPT-4.1 nano',
            'input'          => 0.10,
            'input_gt_200k'  => 0.10,
            'cached_input'   => 0.025,
            'output'         => 0.40,
            'output_gt_200k' => 0.40
        ],
        [
            'match'          => 'gpt-4.1-mini',
            'label'          => 'GPT-4.1 mini',
            'input'          => 0.40,
            'input_gt_200k'  => 0.40,
            'cached_input'   => 0.10,
            'output'         => 1.60,
            'output_gt_200k' => 1.60
        ],
        [
            'match'          => 'gpt-4.1',
            'label'          => 'GPT-4.1',
            'input'          => 2.00,
            'input_gt_200k'  => 2.00,
            'cached_input'   => 0.50,
            'output'         => 8.00,
            'output_gt_200k' => 8.00
        ],
        [
            'match'          => 'o4-mini',
            'label'          => 'o4-mini',
            'input'          => 1.10,
            'input_gt_200k'  => 1.10,
            'cached_input'   => 0.275,
            'output'         => 4.40,
            'output_gt_200k' => 4.40
        ],
        [
            'match'          => 'o3',
            'label'          => 'o3',
            'input'          => 2.00,
            'input_gt_200k'  => 2.00,
            'cached_input'   => 0.50,
            'output'         => 8.00,
            'output_gt_200k' => 8.00
        ],
        // Mistral
        [
            'match'          => 'mistral-small',
            'label'          => 'Mistral Small',
            'input'          => 0.10,
            'input_gt_200k'  => 0.10,
            'cached_input'   => 0.10,
            'output'         => 0.30,
            'output_gt_200k' => 0.30
        ],
        [
            'match'          => 'mistral-large',
            'label'          => 'Mistral Large',
            'input'          => 2.00,
            'input_gt_200k'  => 2.00,
            'cached_input'   => 2.00,
            'output'         => 6.00,
            'output_gt_200k' => 6.00
        ],
        [
            'match'          => 'codestral',
            'label'          => 'Codestral',
            'input'          => 0.30,
            'input_gt_200k'  => 0.30,
            'cached_input'   => 0.30,
            'output'         => 0.90,
            'output_gt_200k' => 0.90
        ]
    ];

    /**
     * Resolves USD/1M-token rates for a given provider type and model identifier.
     */
    public static function resolvePricing(string $providerType, string $model): array {
        $type = strtolower(trim($providerType));
        if ($type === 'ollama') {
            return [
                'matched'        => true,
                'local_free'     => true,
                'label'          => 'Local (Ollama)',
                'input'          => 0.0,
                'input_gt_200k'  => 0.0,
                'cached_input'   => 0.0,
                'output'         => 0.0,
                'output_gt_200k' => 0.0
            ];
        }

        $clean = strtolower(trim($model));
        // Strip OpenRouter-style vendor prefix (e.g. "google/gemini-2.5-pro" -> "gemini-2.5-pro")
        if (strpos($clean, '/') !== false) {
            $parts = explode('/', $clean, 2);
            $clean = $parts[1];
        }

        foreach (self::PRICING_RULES as $rule) {
            if (strpos($clean, $rule['match']) !== false) {
                return array_merge($rule, ['matched' => true, 'local_free' => false]);
            }
        }

        // Conservative fallback for unknown hosted models
        return [
            'matched'        => false,
            'local_free'     => false,
            'label'          => $model !== '' ? $model : 'Unknown model',
            'input'          => 0.50,
            'input_gt_200k'  => 1.00,
            'cached_input'   => 0.125,
            'output'         => 2.00,
            'output_gt_200k' => 3.00
        ];
    }

    /**
     * Computes itemized USD cost estimate from normalized token usage.
     *
     * @param array{
     *   input_tokens?: int,
     *   output_tokens?: int,
     *   thought_tokens?: int,
     *   cached_tokens?: int,
     *   tool_use_tokens?: int
     * } $usage
     */
    public static function estimateCost(
        string $providerType,
        string $model,
        array $usage,
        string $ecoMode = 'standard'
    ): array {
        $rates = self::resolvePricing($providerType, $model);

        $inputTotal = max(0, (int)($usage['input_tokens'] ?? 0));
        $toolUseTokens = max(0, (int)($usage['tool_use_tokens'] ?? 0));
        $cachedTokens = max(0, min($inputTotal, (int)($usage['cached_tokens'] ?? 0)));
        $billableInput = max(0, $inputTotal - $cachedTokens) + $toolUseTokens;

        $outputTokens = max(0, (int)($usage['output_tokens'] ?? 0));
        $thoughtTokens = max(0, (int)($usage['thought_tokens'] ?? 0));

        $longContextTier = ($inputTotal > self::LONG_CONTEXT_THRESHOLD)
            && ($rates['input_gt_200k'] > $rates['input'] || $rates['output_gt_200k'] > $rates['output']);

        $inRate = $longContextTier ? (float)$rates['input_gt_200k'] : (float)$rates['input'];
        $outRate = $longContextTier ? (float)$rates['output_gt_200k'] : (float)$rates['output'];
        $cacheRate = (float)$rates['cached_input'];
        if ($longContextTier && $rates['input'] > 0) {
            $cacheRate = $cacheRate * ($rates['input_gt_200k'] / $rates['input']);
        }

        $eco = strtolower(trim($ecoMode));
        $discount = in_array($eco, ['flex', 'batch'], true) ? 0.5 : 1.0;

        $inputCost = ($billableInput / 1000000.0) * $inRate * $discount;
        $cachedCost = ($cachedTokens / 1000000.0) * $cacheRate * $discount;
        $outputCost = ($outputTokens / 1000000.0) * $outRate * $discount;
        // Thinking tokens are billed at the output token rate
        $thoughtCost = ($thoughtTokens / 1000000.0) * $outRate * $discount;

        $totalUsd = $inputCost + $cachedCost + $outputCost + $thoughtCost;
        $savedByCacheUsd = ($cachedTokens > 0 && $inRate > $cacheRate)
            ? (($cachedTokens / 1000000.0) * ($inRate - $cacheRate) * $discount)
            : 0.0;

        return [
            'currency'             => 'USD',
            'cost_usd'             => round($totalUsd, 6),
            'input_cost_usd'       => round($inputCost, 6),
            'cached_cost_usd'      => round($cachedCost, 6),
            'output_cost_usd'      => round($outputCost, 6),
            'thought_cost_usd'     => round($thoughtCost, 6),
            'saved_by_cache_usd'   => round($savedByCacheUsd, 6),
            'long_context_tier'    => $longContextTier,
            'pricing_matched'      => !empty($rates['matched']),
            'local_free'           => !empty($rates['local_free']),
            'eco_discount_applied' => ($discount < 1.0)
        ];
    }

    /**
     * Exposes the local pricing table and thresholds to the frontend UI.
     */
    public static function getPublicCatalog(): array {
        return [
            'version'                => '2026-12',
            'currency'               => 'USD',
            'unit'                   => 'per_1m_tokens',
            'long_context_threshold' => self::LONG_CONTEXT_THRESHOLD,
            'long_context_warning'   => (int)round(self::LONG_CONTEXT_THRESHOLD * self::LONG_CONTEXT_WARNING_RATIO),
            'models'                 => self::PRICING_RULES
        ];
    }
}
