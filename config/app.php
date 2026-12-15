<?php
/**
 * Yii Application Config
 *
 * Edit this file at your own risk!
 *
 * The array returned by this file will get merged with
 * vendor/craftcms/cms/src/config/app.php and app.[web|console].php, when
 * Craft's bootstrap script is defining the configuration for the entire
 * application.
 *
 * You can define custom modules and system components, and even override the
 * built-in system components.
 *
 * If you want to modify the application config for *only* web requests or
 * *only* console requests, create an app.web.php or app.console.php file in
 * your config/ folder, alongside this one.
 */

use craft\helpers\App;

return [
    'id' => App::env('CRAFT_APP_ID') ?: 'CraftCMS',
    'modules' => [
        'custom-api' => \modules\customapi\CustomApiModule::class,
        'confirm-password' => \modules\confirmpassword\ConfirmPasswordModule::class,
        'customer-accounts' => \modules\customeraccounts\CustomerAccountsModule::class,
        'commerce' => \modules\midcitycommerce\CommerceModule::class,
        'eclipse' => \modules\eclipse\EclipseModule::class,
        'ga4-purchase' => \modules\ga4purchase\Ga4PurchaseModule::class,
        'algolia-search' => \modules\algoliasearch\AlgoliaSearchModule::class,
    ],
    'bootstrap' => [
        'custom-api',
        'confirm-password',
        'customer-accounts',
        'commerce',
        'eclipse',
        'ga4-purchase',
        'algolia-search',
    ],
    'aliases' => [
        '@eclipseapi' => App::env('ECLIPSE_API')
    ],
    'components' => [
        'queue' => [
            'ttr' => 600, // 10 minutes
        ],
        // Forces CP element index searches (incl. the "count-elements" action) onto Craft's
        // cached/scored searchElements() path instead of the slower uncached fallback.
        // See modules\midcitycommerce\services\CpSearchService for details.
        'search' => [
            'class' => \modules\midcitycommerce\services\CpSearchService::class,
        ],
    ]
];
