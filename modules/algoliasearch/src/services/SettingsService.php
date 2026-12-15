<?php

namespace modules\algoliasearch\services;

use Craft;
use craft\events\ConfigEvent;
use modules\algoliasearch\models\Settings;
use yii\base\Component;

/**
 * Settings Service
 * 
 * Handles storage and retrieval of Algolia Search module settings
 */
class SettingsService extends Component
{
    const CONFIG_KEY = 'algoliasearch.settings';

    /**
     * Get settings from project config
     * 
     * @return Settings
     */
    public function getSettings(): Settings
    {
        $config = Craft::$app->getProjectConfig()->get(self::CONFIG_KEY, true) ?? [];
        
        $settings = new Settings();
        $settings->enabled = $config['enabled'] ?? true;
        $settings->enableFallback = $config['enableFallback'] ?? true;
        $settings->customIndexNames = $config['customIndexNames'] ?? [];
        $settings->instantSearchSortBy = (string) ($config['instantSearchSortBy'] ?? '');
        $settings->instantSearchFacetLabels = (string) ($config['instantSearchFacetLabels'] ?? '');
        $settings->instantSearchCategoryPreferredLayout = (bool) ($config['instantSearchCategoryPreferredLayout'] ?? false);
        $settings->suggestedProductsLimit = self::normalizeSuggestedProductsLimit($config['suggestedProductsLimit'] ?? null);
        $settings->recommendEnabled = (bool) ($config['recommendEnabled'] ?? false);

        $hasNewModelKeys = array_key_exists('recommendModelLookingSimilar', $config)
            || array_key_exists('recommendModelRelatedProducts', $config)
            || array_key_exists('recommendModelBoughtTogether', $config);
        $ls = (bool) ($config['recommendModelLookingSimilar'] ?? false);
        $rp = (bool) ($config['recommendModelRelatedProducts'] ?? false);
        $bt = (bool) ($config['recommendModelBoughtTogether'] ?? false);

        if (!$hasNewModelKeys && array_key_exists('recommendModel', $config)) {
            $legacy = self::normalizeLegacyRecommendModelString($config['recommendModel'] ?? null);
            if ($legacy === 'looking-similar') {
                $ls = true;
            } elseif ($legacy === 'bought-together') {
                $bt = true;
            } else {
                $rp = true;
            }
        }
        if (!$ls && !$rp && !$bt) {
            $rp = true;
        }
        $settings->recommendModelLookingSimilar = $ls;
        $settings->recommendModelRelatedProducts = $rp;
        $settings->recommendModelBoughtTogether = $bt;

        $settings->recommendMaxResults = self::normalizeRecommendMaxResults($config['recommendMaxResults'] ?? null);
        $settings->recommendTitleLookingSimilar = (string) ($config['recommendTitleLookingSimilar'] ?? '');
        $settings->recommendTitleRelatedProducts = (string) ($config['recommendTitleRelatedProducts'] ?? '');
        $settings->recommendTitleBoughtTogether = (string) ($config['recommendTitleBoughtTogether'] ?? '');

        return $settings;
    }

    /**
     * Save settings to project config
     * 
     * @param Settings $settings
     * @return bool
     */
    public function saveSettings(Settings $settings): bool
    {
        $settings->suggestedProductsLimit = self::normalizeSuggestedProductsLimit($settings->suggestedProductsLimit);
        $settings->recommendMaxResults = self::normalizeRecommendMaxResults($settings->recommendMaxResults);

        if (
            !$settings->recommendModelLookingSimilar
            && !$settings->recommendModelRelatedProducts
            && !$settings->recommendModelBoughtTogether
        ) {
            $settings->recommendModelRelatedProducts = true;
        }

        if (!$settings->validate()) {
            return false;
        }

        $config = [
            'enabled' => (bool)$settings->enabled,
            'enableFallback' => (bool)$settings->enableFallback,
            'customIndexNames' => $settings->getCustomIndexNamesArray(),
            'instantSearchSortBy' => $settings->instantSearchSortBy,
            'instantSearchFacetLabels' => $settings->instantSearchFacetLabels,
            'instantSearchCategoryPreferredLayout' => (bool) $settings->instantSearchCategoryPreferredLayout,
            'suggestedProductsLimit' => $settings->suggestedProductsLimit,
            'recommendEnabled' => (bool) $settings->recommendEnabled,
            'recommendModelLookingSimilar' => (bool) $settings->recommendModelLookingSimilar,
            'recommendModelRelatedProducts' => (bool) $settings->recommendModelRelatedProducts,
            'recommendModelBoughtTogether' => (bool) $settings->recommendModelBoughtTogether,
            'recommendMaxResults' => $settings->recommendMaxResults,
            'recommendTitleLookingSimilar' => $settings->recommendTitleLookingSimilar,
            'recommendTitleRelatedProducts' => $settings->recommendTitleRelatedProducts,
            'recommendTitleBoughtTogether' => $settings->recommendTitleBoughtTogether,
        ];

        Craft::$app->getProjectConfig()->set(self::CONFIG_KEY, $config);

        return true;
    }

    /**
     * @param mixed $value
     */
    private static function normalizeSuggestedProductsLimit(mixed $value): int
    {
        $n = is_numeric($value) ? (int) $value : 10;
        if ($n < 1) {
            return 10;
        }
        if ($n > 50) {
            return 50;
        }

        return $n;
    }

    /**
     * @return 'related-products'|'bought-together'|'looking-similar'
     */
    private static function normalizeLegacyRecommendModelString(mixed $value): string
    {
        $m = is_string($value) ? trim($value) : '';

        return in_array($m, ['related-products', 'bought-together', 'looking-similar'], true) ? $m : 'related-products';
    }

    private static function normalizeRecommendMaxResults(mixed $value): int
    {
        $n = is_numeric($value) ? (int) $value : 8;
        if ($n < 1) {
            return 8;
        }
        if ($n > 30) {
            return 30;
        }

        return $n;
    }

    /**
     * Register project config event handlers
     */
    public function registerProjectConfigHandlers(): void
    {
        $projectConfigService = Craft::$app->getProjectConfig();

        $projectConfigService->onUpdate(
            self::CONFIG_KEY,
            function(ConfigEvent $event) {
                // Settings are automatically handled by project config
                // This is here for future use if needed
            }
        );
    }
}
