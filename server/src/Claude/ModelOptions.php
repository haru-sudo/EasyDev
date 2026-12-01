<?php

declare(strict_types=1);

namespace EasyDev\Claude;

use EasyDev\Support\Settings;

/** Model-dependent request options (thinking, effort, refusal fallbacks). */
final class ModelOptions
{
    public const MODELS = [
        'claude-opus-5-5' => 'Claude Opus 5.5',
        'claude-sonnet-5-5' => 'Claude Sonnet 5.5',
        'claude-haiku-5-5' => 'Claude Haiku 5.5',
        'claude-fable-5-2' => 'Claude Fable 5.2',
    ];

    public const EFFORTS = ['low', 'medium', 'high', 'xhigh', 'max'];

    /** Models that accept the server-side `fallbacks: "default"` parameter. */
    private const FALLBACK_MODELS = ['claude-fable-5-2', 'claude-fable-5-1', 'claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5'];

    /** @return array<string,mixed> named params shared by all requests */
    public static function forSettings(Settings $s): array
    {
        $model = (string) $s->get('claude_model');
        $effort = (string) $s->get('claude_effort');
        $legacy = str_starts_with($model, 'claude-haiku-4') || str_starts_with($model, 'claude-sonnet-4-5') || str_starts_with($model, 'claude-3');
        $params = ['model' => $model];
        if (!$legacy) {
            $params['thinking'] = ['type' => 'adaptive'];
            if (in_array($effort, self::EFFORTS, true)) {
                $params['outputConfig'] = ['effort' => $effort];
            }
        }
        if ($s->get('claude_fallbacks') === '1' && in_array($model, self::FALLBACK_MODELS, true)) {
            $params['fallbacks'] = 'default';
            $params['betas'] = ['server-side-fallback-2026-07-01'];
        }
        return $params;
    }
}
