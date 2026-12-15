<?php

namespace modules\algoliasearch\services;

use Algolia\AlgoliaSearch\Api\RecommendClient;
use Algolia\AlgoliaSearch\Api\SearchClient;
use craft\helpers\App;

/**
 * Algolia Application ID and API keys from environment (.env), not Craft plugin settings.
 *
 * Two keys are used:
 * - ALGOLIA_SEARCH_API_KEY: public, browser-only key (ACL `search`, rate-limited per IP/hour).
 *   It is rendered into the page for InstantSearch.js and must never be used by PHP, because all
 *   server requests share one IP and would exhaust the per-IP quota for the whole site.
 * - ALGOLIA_SERVER_API_KEY: server-only key (ACL `search` + `settings`, no per-IP limit) used by the
 *   PHP Search/Recommend clients. Never expose it to the browser. Falls back to
 *   ALGOLIA_SEARCH_API_KEY when unset so existing environments keep working until it is added.
 */
final class AlgoliaCredentials
{
    public static function applicationId(): string
    {
        return self::env('ALGOLIA_APPLICATION_ID');
    }

    /**
     * Public, rate-limited key for the browser only.
     */
    public static function searchApiKey(): string
    {
        return self::env('ALGOLIA_SEARCH_API_KEY');
    }

    /**
     * Server-only key for PHP clients. Falls back to the browser key if not configured.
     */
    public static function serverApiKey(): string
    {
        $key = self::env('ALGOLIA_SERVER_API_KEY');

        return $key !== '' ? $key : self::searchApiKey();
    }

    public static function isConfigured(): bool
    {
        return self::applicationId() !== '' && self::serverApiKey() !== '';
    }

    public static function createSearchClient(): ?SearchClient
    {
        $applicationId = self::applicationId();
        $apiKey = self::serverApiKey();
        if ($applicationId === '' || $apiKey === '') {
            return null;
        }

        try {
            return SearchClient::create($applicationId, $apiKey);
        } catch (\Throwable) {
            return null;
        }
    }

    public static function createRecommendClient(): ?RecommendClient
    {
        $applicationId = self::applicationId();
        $apiKey = self::serverApiKey();
        if ($applicationId === '' || $apiKey === '') {
            return null;
        }

        try {
            return RecommendClient::create($applicationId, $apiKey);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function env(string $name): string
    {
        return trim((string) App::parseEnv((string) (App::env($name) ?? '')));
    }
}
