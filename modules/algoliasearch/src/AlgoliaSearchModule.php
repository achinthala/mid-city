<?php

namespace modules\algoliasearch;

use Craft;
use craft\events\RegisterCpNavItemsEvent;
use craft\events\RegisterTemplateRootsEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\web\twig\variables\Cp;
use craft\web\UrlManager;
use craft\web\View;
use yii\web\Response;
use modules\algoliasearch\services\AlgoliaRecommendService;
use modules\algoliasearch\services\AlgoliaSearchService;
use modules\algoliasearch\services\ProductFeedExportService;
use modules\algoliasearch\services\ProductTypeCategoryService;
use modules\algoliasearch\services\SettingsService;
use yii\base\Event;
use yii\base\Module;

/**
 * Algolia Search Module
 * 
 * This module provides Algolia search integration for Craft CMS products.
 * It handles all Algolia-related search functionality, including:
 * - Product search via Algolia
 * - Facet retrieval for filtering
 * - Size attribute extraction
 * - Index name resolution
 * - Optional Recommend API integration (related / bought-together)
 * 
 * @property AlgoliaSearchService $search
 * @property SettingsService $settings
 * @property AlgoliaRecommendService $recommend
 * @property ProductFeedExportService $productFeed
 * @property ProductTypeCategoryService $productTypeCategories
 */
class AlgoliaSearchModule extends Module
{
    /**
     * Initializes the module
     */
    public function init(): void
    {
        parent::init();

        // Define custom alias
        Craft::setAlias('@algolia-search', __DIR__);

        // Set controller namespace
        if (Craft::$app->getRequest()->getIsConsoleRequest()) {
            $this->controllerNamespace = 'modules\\algoliasearch\\console\\controllers';
        } else {
            $this->controllerNamespace = 'modules\\algoliasearch\\controllers';
        }

        // Register services
        $this->setComponents([
            'search' => AlgoliaSearchService::class,
            'settings' => SettingsService::class,
            'recommend' => AlgoliaRecommendService::class,
            'productFeed' => ProductFeedExportService::class,
            'productTypeCategories' => ProductTypeCategoryService::class,
        ]);

        // Register template roots
        Event::on(
            View::class,
            View::EVENT_REGISTER_CP_TEMPLATE_ROOTS,
            function (RegisterTemplateRootsEvent $event) {
                $event->roots['algolia-search'] = __DIR__ . '/templates';
            }
        );

        // Register CP routes
        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_CP_URL_RULES,
            function (RegisterUrlRulesEvent $event) {
                $event->rules['algolia-search/settings'] = 'algolia-search/settings/index';
                $event->rules['algolia-search/settings/save'] = 'algolia-search/settings/save';
                $event->rules['algolia-search/product-feed'] = 'algolia-search/product-feed/index';
                $event->rules['algolia-search/product-feed/generate'] = 'algolia-search/product-feed/generate';
            }
        );

        // Register CP navigation item
        Event::on(
            Cp::class,
            Cp::EVENT_REGISTER_CP_NAV_ITEMS,
            function (RegisterCpNavItemsEvent $event) {
                $user = Craft::$app->getUser()->getIdentity();
                if (!$user?->admin) {
                    return;
                }

                $allowAdminChanges = (bool) Craft::$app->getConfig()->getGeneral()->allowAdminChanges;
                $subnav = [];

                if ($allowAdminChanges) {
                    $subnav['settings'] = [
                        'label' => 'Settings',
                        'url' => 'algolia-search/settings',
                    ];
                }

                $subnav['product-feed'] = [
                    'label' => 'Product Feed',
                    'url' => 'algolia-search/product-feed',
                ];

                $event->navItems[] = [
                    'id' => 'algolia-search',
                    'label' => 'Algolia Search',
                    'url' => $allowAdminChanges ? 'algolia-search/settings' : 'algolia-search/product-feed',
                    'icon' => '@appicons/search.svg',
                    'subnav' => $subnav,
                ];
            }
        );

        // Register project config handlers
        $this->settings->registerProjectConfigHandlers();
    }
}
