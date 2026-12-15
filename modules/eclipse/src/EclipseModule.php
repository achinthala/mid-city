<?php

namespace modules\eclipse;

use Craft;
use craft\elements\Entry;
use craft\events\ModelEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\feedme\events\FeedDataEvent;
use craft\feedme\events\FeedProcessEvent;
use craft\feedme\services\DataTypes;
use craft\feedme\services\Process;
use craft\helpers\ElementHelper;
use craft\log\MonologTarget;
use craft\web\twig\variables\CraftVariable;
use craft\web\UrlManager;
use DateTime;
use modules\customapi\elements\Product;
use modules\eclipse\services\EclipseService;
use modules\eclipse\services\FeedmeService;
use modules\eclipse\services\ProductsService;
use Monolog\Formatter\LineFormatter;
use Psr\Log\LogLevel;
use yii\base\Module;
use yii\base\Event;



/**
 * Custom module class.
 *
 * This class will be available throughout the system via:
 * `Craft::$app->getModule('custom-api')`.
 *
 * You can change its module ID ("custom-api") to something else from
 * config/app.php.
 *
 * If you want the module to get loaded on every request, uncomment this line
 * in config/app.php:
 *
 *     'bootstrap' => ['custom-api']
 */

class EclipseModule extends Module
{

    const LOGFILE = 'eclipse';

    /**
     * Log to eclipse log file
     * @param   string  $message
     */
    public static function log(string $message) {        
        Craft::info($message, self::LOGFILE);
    }

    // Public Methods
    // =========================================================================

    public function init(): void
    {
        // Call the `Module::init()` method, which will do its own initializations
        parent::init();

        // Define a custom alias using the module ID
        Craft::setAlias('@eclipse', __DIR__);

        // Set the controllerNamespace based on whether this is a console or web request
        if (Craft::$app->getRequest()->getIsConsoleRequest()) {
            $this->controllerNamespace = 'modules\\eclipse\\console\\controllers';
        } else {
            $this->controllerNamespace = 'modules\\eclipse\\controllers';
        }

        // Your custom code will go here

        // Register new endpoints
        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_SITE_URL_RULES,
            function (RegisterUrlRulesEvent $event) {
                $event->rules = array_merge($event->rules, [
                    'GET api/eclipse/products/inventory' => 'eclipse/products/inventory', //deprecated
                    'GET api/eclipse/products/price-inventory' => 'eclipse/products/price-inventory',
                    'GET api/eclipse/products/price-inventories' => 'eclipse/products/price-inventories',
                ]);
            }
        );

        // Load Services
        $this->setComponents([
            'eclipse' => EclipseService::class,
            'products' => ProductsService::class,
        ]);

        // extend twig with products service
        Event::on(
            CraftVariable::class,
            CraftVariable::EVENT_INIT,
            function (Event $e) {
                /** @var CraftVariable $variable */
                $variable = $e->sender;

                // Attach a service:
                // $variable->set('eclipse', EclipseService::class);
                $variable->set('eclipseProducts', ProductsService::class);
            }
        );


        // Clear product cache if option is set to true on save
        // Ensure productId is unique
        Event::on(Entry::class, Entry::EVENT_BEFORE_SAVE, function (ModelEvent $event) {
            $entry = $event->sender;

            // only proceed when saving published products
            if (ElementHelper::isDraftOrRevision($entry)) return;
            if ( !Product::isProduct($entry) ) return;

            // require unique productId
            $ps = new ProductsService();
            $existingProd = $ps->productIdExists($entry->productId, $entry->id);
            
            if ($existingProd) {

                $entry->addError('productId', 'This product id is already assigned to ' . $existingProd);

                $event->isValid = false;
            }


            // syncing product price
            // if ($entry->syncProductPrice == true) {
            //     $ps = new ProductsService();

            //     // turn off sync option
            //     $entry->syncProductPrice = false;
            //     Craft::$app->elements->saveElement($entry);

            //     // clear product cache
            //     $ps->clearProductPriceCache($entry->productId);
            // }
        });


        // Enable feedme support for Eclipse URLs
        Event::on(DataTypes::class, DataTypes::EVENT_BEFORE_FETCH_FEED, function (FeedDataEvent $event) {
            $originalURL = $event->url;

            // make sure to process this alias first, if present!
            if (str_starts_with($event->url, "@eclipseapi")) {
                $event->url = Craft::getAlias($event->url);
            }

            // If the url starts with the eclipse api base url, hijack the request and add the eclipse session token
            if (str_starts_with($event->url, EclipseService::eclipseBaseApi())) {
                // if system is in maintenance mode, do not process feeds
                if ( $this->isEclipseFeedDisabled() ) {
                    throw new \Error("Eclipse Syncing Disabled - cannot process feed", 400);
                }

                $es = new EclipseService();
                $fms = new FeedmeService();

                $lastRunTime = new DateTime('-2 minutes');

                $url = $fms->parseUrl($event->url);
                $data = $es->fetchWithToken($url);

                if (!isset($data?->results)) {
                    error_log("DATA NOT SET FROM ECLIPSE");
                    $es->logEclipseApiFailure('data-sync', [
                        "time" => new DateTime(),
                        "url" => $url
                    ]);
                }

                // parse eclipse order data
                if (isset($data?->results[0]?->openLineIds) || isset($data?->results[0]?->payments)) {
                    $data->results = $es->parseOrderResults($data->results);
                }

                $fms->applyPaginationUrl($data, $url);

                // $route = str_replace(EclipseService::eclipseBaseApi(), "", $event->url);

                // This will set the feed's data
                $event->response = [
                    'success' => (bool)$data,
                    'data' => json_encode($data)
                ];

                // trigger event to further edit event after fetching eclipse results
                Event::trigger(DataTypes::class, FeedmeService::EVENT_AFTER_FETCH_ECLIPSE_FEED, $event);

                // cache last run, use this if about to query
                if (!!$data) {
                    // save last run time
                    $fms = new FeedmeService();
                    $fms->cacheLastRunUrl($event->feedId, $originalURL, $lastRunTime);
                }
            }
        });

        Event::on(DataTypes::class, DataTypes::EVENT_AFTER_PARSE_FEED, function(FeedDataEvent $event) {
            // filter alternate shipping addresses that are disabled
            if (isset($event->response['data'][0]['alternateShippingAddresses'])) {
                $event->response['data'] = array_map(function($result) {
                    $result['alternateShippingAddresses'] = array_values(array_filter(
                        $result['alternateShippingAddresses'],
                        fn($x) => ($x['isShippingAddressActive'] ?? false)
                    ));
                    return $result;
                }, $event->response['data']);
                
            }
        });


        // update last run dates from feed cache

        Event::on(Process::class, Process::EVENT_BEFORE_PROCESS_FEED, function(FeedProcessEvent $event) {

            // if system is in maintenance mode, do not process eclipse feeds
            if (
                $this->isEclipseFeedDisabled()
                && (
                    str_starts_with($event->feed['feedUrl'], '@eclipseapi')
                    || str_starts_with($event->feed['feedUrl'], EclipseService::eclipseBaseApi())
                )
            ) {
                $event->isValid = false;
                throw new \Error("Eclipse Syncing Disabled - cannot process feed", 400);
            }

            $url = $event->feed->feedUrl;

            $fms = new FeedmeService();
            $lastRunTime = $fms->getLastRunCache($event->feed->id, $url);

            if ($lastRunTime) {
                $fms->saveLastRanDate($url, $lastRunTime);
            }
        });

        $this->_setCustomLogger();
        
    }

    public function getName()
    {
        return 'Eclipse Craft Service';
    }
    public function getVersion()
    {
        return '1.0.0';
    }
    public function getDeveloper()
    {
        return 'Trevor - EdenCreative';
    }
    public function getDeveloperUrl()
    {
        return 'https://edencreative.co';
    }
    

    private function _setCustomLogger() {

        // Register a custom log target, keeping the format as simple as possible.
        Craft::getLogger()->dispatcher->targets[] = new MonologTarget([
            'name' => self::LOGFILE,
            'categories' => [self::LOGFILE],
            'level' => LogLevel::INFO,
            'logContext' => false,
            'allowLineBreaks' => false,
            'formatter' => new LineFormatter(
                format: "%datetime% %message%\n",
                dateFormat: 'Y-m-d H:i:s',
            ),
        ]);
    }

    /**
     * Check the 'Disable Eclipse Sync' global field value.
     * 
     * @return bool
     */
    private function isEclipseFeedDisabled(): bool
    {
        // Fetch the 'Site Controls' global set
        $systemSettings = Craft::$app->globals->getSetByHandle('systemSettings');


        // Default to 'live' if the field isn't found or there's an issue
        if ( !isset($systemSettings?->disableEclipseSync) ) return false;
        
        return $systemSettings->disableEclipseSync;
    }
}
