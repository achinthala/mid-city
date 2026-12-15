<?php

namespace modules\algoliasearch\services;

use modules\midcitycommerce\CommerceModule;

/**
 * MC number query normalization before Algolia product search.
 *
 * Canonical (full trimmed query only): "mc" / "m c" + optional separators
 * (# : . - spaces) + optional "NO"/"NO." + digits (+ optional trailing letters).
 * Near-miss: whole-word "mc" and a digit somewhere (when canonical did not match)
 * → do not rewrite; optionally log as mc_candidate.
 */
class McQueryNormalizer
{
    private const CANONICAL_PATTERN = '/^m\s*c[\s#.:\-]*(?:no\.?\s*)?(\d+)(?:[a-z].*)?$/i';

    private const NEAR_MISS_PATTERN = '/\bmc\b.*\d|\d.*\bmc\b/i';

    /** @var array<string, true> */
    private static array $nearMissLogged = [];

    /**
     * @return array{query: string, rewritten: bool, nearMiss: bool, original: string}
     */
    public static function analyze(string $query): array
    {
        $original = $query;
        $trimmed = trim($query);

        if ($trimmed === '') {
            return [
                'query' => $original,
                'rewritten' => false,
                'nearMiss' => false,
                'original' => $original,
            ];
        }

        if (preg_match(self::CANONICAL_PATTERN, $trimmed, $matches)) {
            return [
                'query' => $matches[1],
                'rewritten' => true,
                'nearMiss' => false,
                'original' => $original,
            ];
        }

        $nearMiss = (bool) preg_match(self::NEAR_MISS_PATTERN, $trimmed);

        return [
            'query' => $original,
            'rewritten' => false,
            'nearMiss' => $nearMiss,
            'original' => $original,
        ];
    }

    /**
     * Rewrite canonical MC queries; optionally log near-misses once per request.
     */
    public static function normalizeForAlgolia(string $query, bool $logNearMiss = true): string
    {
        $result = self::analyze($query);

        if ($logNearMiss && $result['nearMiss']) {
            self::logNearMissOnce(trim($result['original']));
        }

        return $result['rewritten'] ? $result['query'] : $query;
    }

    private static function logNearMissOnce(string $trimmedQuery): void
    {
        if ($trimmedQuery === '' || isset(self::$nearMissLogged[$trimmedQuery])) {
            return;
        }

        self::$nearMissLogged[$trimmedQuery] = true;

        try {
            CommerceModule::log('no results for: [mc_candidate] ' . $trimmedQuery, 'search');
        } catch (\Throwable $e) {
            // logging must never break search
        }
    }
}
