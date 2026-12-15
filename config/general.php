<?php
/**
 * General Configuration
 *
 * All of your system's general configuration settings go in here. You can see a
 * list of the available settings in vendor/craftcms/cms/src/config/GeneralConfig.php.
 *
 * @see \craft\config\GeneralConfig
 */

use craft\config\GeneralConfig;
use craft\helpers\App;

$isDev = App::env('CRAFT_ENVIRONMENT') === 'dev';
$isProd = App::env('CRAFT_ENVIRONMENT') === 'production';
$allowAdmin = ($isDev or App::env('CRAFT_ALLOW_ADMIN_CHANGES') == 'true');

return GeneralConfig::create()
    // Set the default week start day for date pickers (0 = Sunday, 1 = Monday, etc.)
    ->defaultWeekStartDay(1)
    // Prevent generated URLs from including "index.php"
    ->omitScriptNameInUrls()
    // Enable Dev Mode on the dev environment (see https://craftcms.com/guides/what-dev-mode-does)
    ->devMode($isDev)
    // Only allow administrative changes on the dev environment
    ->allowAdminChanges($allowAdmin)
    // Disallow robots everywhere except the production environment
    ->disallowRobots(!$isProd)
    // ->softDeleteDuration(1)

    ->resourceBasePath(dirname(__DIR__) . '/web/cpresources')

    // disable template caching if in dev environment
    ->enableTemplateCaching(!$isDev)

    // 3 hours
    ->userSessionDuration(10800)

    // disable elevated session support
    // ->elevatedSessionDuration(0)

    // Max entry revisions
    ->maxRevisions(10)
    
    // ->enableCsrfProtection(false)
    // change admin url
    ->cpTrigger('access-panel')

    // craft security configuration
    ->sendPoweredByHeader(false)
    ->preventUserEnumeration(true)
    // ->userSessionDuration(3600) // 1 hour

    ->enableTemplateCaching(!$isDev)

;
