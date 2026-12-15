<?php

namespace modules\midcitycommerce\services\feedme;

use Craft;
use craft\base\Component;
use craft\feedme\events\FeedDataEvent;
use craft\feedme\events\FeedProcessEvent;
use craft\feedme\queue\jobs\FeedImport;
use craft\feedme\services\DataTypes;
use craft\feedme\services\Process;
use craft\queue\Queue as CraftQueue;
use DateTime;
use modules\eclipse\services\EclipseService;
use modules\eclipse\services\FeedmeService as EclipseFeedMeService;
use modules\midcitycommerce\elements\Order;
use modules\midcitycommerce\services\LineItemService;
use modules\midcitycommerce\services\OrderGenerationService;
use yii\base\Event;
use yii\queue\PushEvent;
use yii\queue\Queue;

/**
 *  @property       EclipseService  $eclipseService     Eclipse Service
 *  @property       LineItemService $lineItemService    Line Item Service
 *  @property       OrderGenerationService $orderGenerationService  Order Generation Service
 */

class OrderImportService extends Component {

    private const ORDER_SYNC_FEED_ID = 6;

    /**
     * @var EclipseService eclipseService
     */
    private $_eclipseService;

    /**
     * @var LineItemService lineItemService
     */
    private $_lineItemService;

    /**
     * @var OrderGenerationService orderGenerationService
     */
    private $_orderGenerationService;


    public function __construct(array $config = []) {

        parent::__construct($config);
    }

    public function loadEventHandlers() {

        // Prevent order imports from overlapping
        Event::on(
            Queue::class,
            Queue::EVENT_BEFORE_PUSH,
            function (PushEvent $event) {
                if (!($event->job instanceof FeedImport)) {
                    return;
                }

                $feedId = (int)($event->job->feed->id ?? 0);
                if ($feedId !== self::ORDER_SYNC_FEED_ID) {
                    return;
                }

                if (str_contains($event->job->feed->feedUrl ?? '', 'startIndex=')) {
                    return;
                }

                $expectedDescription = 'Running Order Sync feed.';

                try {
                    $queue = Craft::$app->getQueue();

                    foreach ($queue->getJobInfo() ?? [] as $job) {
                        if (
                            ($job['description'] ?? '') === $expectedDescription
                            && ($job['status'] ?? '') !== CraftQueue::STATUS_FAILED
                        ) {
                            $event->handled = true;
                            break;
                        }
                    }
                } catch (\Error $e) {
                    error_log('error checking for duplicate feed');
                }
            }
        );


        // need to encode data for line items and generations to avoid flattening

        // include json option for lines / generations
        Event::on(DataTypes::class, DataTypes::EVENT_AFTER_PARSE_FEED, function(FeedDataEvent $event) {
            $this->_encodeNestedData($event);
        });


        // Process lines, generations, order data
        Event::on(Process::class, Process::EVENT_STEP_BEFORE_ELEMENT_SAVE, function(FeedProcessEvent $event) {
            if (!$this->isOrderImport($event)) {
                return;
            }

            // set next gen attribute
            $event->element->nextGenId = $event->feedData['nextGenId'];

            // set comments
            $event->element->comments = $event->feedData['comments:reduced'] ?? null;


            // import line items and generations
            $this->_importLineItems($event);
            $this->_importGenerations($event);
            $this->_applyFirstGenAttributes($event);

            $event->element->dateUpdated = new DateTime('now');

            // save element regardless of changes to trigger line item and generation saving
            if (!Craft::$app->elements->saveElement($event->element)) {
                error_log("ERROR - could not save element:");
                error_log(json_encode($event->element));
            } else {
                $this->_logOrderSyncSerials($event);
            }

        });


        $this->_handlePaginatedOrderGenerations();
    }


    /**
     * Check whether the feed process event should be allowed for this service
     * @param   FeedProcessEvent    $event
     * @return  bool
     */
    public function isOrderImport(FeedProcessEvent $event): bool {
        return ($event->element instanceof Order);
    }

    public function getEclipseService(): EclipseService
    {
        if (!$this->_eclipseService) {
            $this->_eclipseService = new EclipseService();
        }

        return $this->_eclipseService;
    }

    public function getLineItemService(): LineItemService
    {
        if (!$this->_lineItemService) {
            $this->_lineItemService = new LineItemService();
        }

        return $this->_lineItemService;
    }

    public function getOrderGenerationService(): OrderGenerationService
    {
        if (!$this->_orderGenerationService) {
            $this->_orderGenerationService = new OrderGenerationService();
        }

        return $this->_orderGenerationService;
    }



    // ========== PRIVATE METHODS ========== //

    /**
     * Log serial numbers saved during full order sync (feed #6).
     */
    private function _logOrderSyncSerials(FeedProcessEvent $event): void
    {
        /** @var Order $order */
        $order = $event->element;
        $eclipseOid = $order->eclipseOid;
        if (!$eclipseOid) {
            return;
        }

        $serialCount = LineItemService::countSerialNumbersOnLineItems($order->getLineItems());

        Craft::info(sprintf(
            'Order sync (feed %d) for order %s: %d serial(s) saved on line items.',
            (int)($event->feed['id'] ?? 0),
            $eclipseOid,
            $serialCount
        ), 'serial-numbers');
    }

    /**
     * Encode line item and generation data as JSON
     * @param   FeedDataEvent    $event
     */
    private function _encodeNestedData(FeedDataEvent &$event) {
        if (isset($event->response['data'][0]['generations'])) {
            $event->response['data'] = array_map(function($result) {
                $result['generations:JSON'] = json_encode($result['generations'] ?? []);
                return $result;
            }, $event->response['data']);
        }
        if (isset($event->response['data'][0]['lines'])) {
            $event->response['data'] = array_map(function($result) {
                $result['lines:JSON'] = json_encode($result['lines'] ?? []);
                return $result;
            }, $event->response['data']);
        }
        if (isset($event->response['data'][0]['paymentsByGeneration'])) {
            $event->response['data'] = array_map(function($result) {
                $result['paymentsByGeneration:JSON'] = json_encode($result['paymentsByGeneration'] ?? []);
                return $result;
            }, $event->response['data']);
        }
        if (isset($event->response['data'][0]['comments'])) {
            $event->response['data'] = array_map(function($result) {
                $result['comments:reduced'] = join(
                    "<br>",
                    array_filter(
                        array_map(
                            fn($c) => $c['comment'] ?? null,
                            $result['comments']
                        )
                    )
                );
                return $result;
            }, $event->response['data']);
        }
    }

    /**
     * Import line items to order
     * @param   FeedProcessEvent    $event
     */
    private function _importLineItems(FeedProcessEvent &$event) {
        if (empty($event->feedData['lines:JSON'])) return;

        $lineItemData = json_decode($event->feedData['lines:JSON']);

        // Preload data
        $productIds = array_map(fn($data) => $data->productId, $lineItemData);
        $this->lineItemService->preloadProducts($productIds);

        // set line-items from eclipse results
        $lineItems = [];
        foreach ($lineItemData as $lineData) {
            $convertedLineItems = $this->lineItemService->createLineItemFromEclipseData($lineData, $event->element);
            foreach($convertedLineItems as $lineItem) {
                $lineItems[] = $lineItem;
            }
        }
        $event->element->setLineItems($lineItems);
        $this->lineItemService->clearProductData();
    }

    /**
     * Import line items to order
     * @param   FeedProcessEvent    $event
     */
    private function _importGenerations(FeedProcessEvent &$event) {
        if (empty($event->feedData['generations:JSON'])) return;

        $generationData = json_decode($event->feedData['generations:JSON']);
        $paymentData = json_decode($event->feedData['paymentsByGeneration:JSON']);

        if (!empty($generationData[0]?->orderedByName)) {
            $event->element->orderedBy = $generationData[0]->orderedByName;
        }

        // set generations from eclipse results
        $generations = [];
        foreach ($generationData as $data) {

            $amount = $this->eclipseService->getArPaymentFromGlPostings($data->glPostings);
            if ($amount) $amount = abs($amount);


            // add payment date to data
            if (isset($data->generationId) && isset($paymentData->{$data->generationId})) {
                $data->paymentDate = $paymentData->{$data->generationId};
            } else if ($amount && isset($paymentData->{"amount:$amount"})) {
                $data->paymentDate = $paymentData->{"amount:$amount"};
            }

            $generation = $this->orderGenerationService->createOrderGeneration(
                null,
                (array)$data,
                $event->element
            );
            $generations[] = $generation;
        }
        $event->element->setGenerations($generations);
    }


    /**
     * Apply attributes from the first generation
     * @param   FeedProcessEvent    $event
     */
    private function _applyFirstGenAttributes(FeedProcessEvent &$event) {
        $firstGen = $event->element?->generations[0] ?? null;
        if (!$firstGen) return;

        $event->element->email = $firstGen->emailAddress;
        $event->element->phone = $firstGen->phoneNumber;
        $event->element->billToId = $firstGen->billToId;
        $event->element->customerPONumber = $firstGen->poNumber;
        $event->element->orderDate = $firstGen->orderDate;
    }

    /**
     * @param   int|string  $feedId pass a unique id to track the correct feed ($feed['id'])
     * @return  string
     */
    private function _getCurrentOrderCacheKey(int|string $feedId) : string {
        return "mccommerce:feed#$feedId-currentOrder";
    }

    /**
     * @param   int|string  $feedId pass a unique id to track the correct feed ($feed['id'])
     * @return  string
     */
    private function _getLastUpdatedCacheKey(int|string $feedId) : string {
        return "mccommerce:feed#$feedId-last-updated-timestamp";
    }

    /**
     * @param   int|string  $feedId pass a unique id to track the correct feed ($feed['id'])
     * @return  string
     */
    private function _getCurrentGenerationsCacheKey(int|string $feedId) : string {
        return "mccommerce:feed#$feedId-orderGenerations";
    }

    private function _handlePaginatedOrderGenerations(): void {
        // TODO - cannot assume that results are all ordered/grouped by order ID. Have to store cache until the END of the feed
            // or, temp fix, until the lastUpdateDateTime changes
        // 1 - DONE restructure cache to give an object with order ID keys and generationIds as an array value
        // 2 - DONE loop through and clean out generations at the very end (and when lastUpdated changes)
        // 3 - DONE to determine the "end" of a feed, check metadata to see if there is a pagination url
        // 4 - DONE if no metadata, clean up at the end of the feed
        // 5 - if a feed url returns no results, we need to make sure the cleanup still runs

        // NOTE all caches should be stored with current feed ID.
        // Consider a URL, timestamp, or something to track this iteration of the feed,
        //  just in case it's running in multiple instances simultaneously.

        Event::on(DataTypes::class, EclipseFeedMeService::EVENT_AFTER_FETCH_ECLIPSE_FEED, function (FeedDataEvent $event) {
            $feedId = $event->feedId;

            $lastUpdatedCacheKey = $this->_getLastUpdatedCacheKey($feedId);
            $currentGenerationsCacheKey = $this->_getCurrentGenerationsCacheKey($feedId);

            // TODO If querying by eclipseOid : we have all generations included in the order. Handle this differently.
            $queryById = false;
            if ($queryById) {

            }

            // ELSE :
            // if no initial index or index is 1, clear the current order and order generations cache
            $responseData = json_decode($event->response['data']);
            $metadata = $responseData->metadata ?? null;
            $resetOrderCache = ( !$metadata || 1 == ($metadata->startIndex ?? 1) );
            if ( $resetOrderCache ) {
                Craft::$app->cache->set($lastUpdatedCacheKey, null);
                Craft::$app->cache->set($currentGenerationsCacheKey, []);
            }

        });

        Event::on(Process::class, Process::EVENT_STEP_BEFORE_ELEMENT_SAVE, function(FeedProcessEvent $event) {
            if (!$this->isOrderImport($event)) return;

            $feed = $event->feed;
            $order = $event->element;

            $lastUpdatedCacheKey = $this->_getLastUpdatedCacheKey($feed['id']);
            $currentGenerationsCacheKey = $this->_getCurrentGenerationsCacheKey($feed['id']);

            $lastUpdated = Craft::$app->cache->get($lastUpdatedCacheKey);
            $cachedGens = Craft::$app->cache->get($currentGenerationsCacheKey);
            if (!is_array($cachedGens)) {
                $cachedGens = [];
            }

            // for each element, compare the eclipseOid with the current order cache
            // if different, the previous order has finished importing.
            if (!$lastUpdated || $lastUpdated < $event->feedData['lastUpdateDateTime']) {
                // Remove generations not in the gernerations cache
                    $ogs = new OrderGenerationService();
                    foreach ($cachedGens as $key => $ids) {
                        if (!is_array($ids) || !count($ids)) continue;
                        $ogs->deleteOrphanedGenerations($key, $ids);
                    }

                    $cachedGens = [];

                // Remove orphaned orderLines

                // Set the current order cache to the current order, reset order generations cache
                Craft::$app->cache->set($currentGenerationsCacheKey, []);
            }

            // set last updated cache and add generations
            Craft::$app->cache->set($lastUpdatedCacheKey, $event->feedData['lastUpdateDateTime']);

            // Add the current generationId to order generations cache
            if (!isset($cachedGens[$order->eclipseOid])) {
                $cachedGens[$order->eclipseOid] = [];
            }
            $newGenerations = array_map(fn($gen) => $gen->generationId, $order->generations);
            $cachedGens[$order->eclipseOid] = array_unique(array_merge($cachedGens[$order->eclipseOid], $newGenerations));

            Craft::$app->cache->set($currentGenerationsCacheKey, $cachedGens);
        });



        // Caching system to catch pagination on order generations and remove old generation IDs
        Event::on(Process::class, Process::EVENT_AFTER_PROCESS_FEED, function(FeedProcessEvent $event) {
            $feed = $event->feed;
            if (Order::class != $feed->elementType) return;

            // IF no pagination URL
            if (!$feed['paginationUrl']) {
                $lastUpdatedCacheKey = $this->_getLastUpdatedCacheKey($feed['id']);
                $currentGenerationsCacheKey = $this->_getCurrentGenerationsCacheKey($feed['id']);

                /***  done importing. ***/
                // Remove generations not in the generations cache
                $ogs = new OrderGenerationService();
                $cachedGens = Craft::$app->cache->get($currentGenerationsCacheKey);
                if (!is_array($cachedGens)) {
                    $cachedGens = [];
                }

                foreach ($cachedGens as $key => $ids) {
                    if (!is_array($ids) || !count($ids)) continue;
                    $ogs->deleteOrphanedGenerations($key, $ids);
                }

                // Clear current order and order generations cache
                Craft::$app->cache->set($lastUpdatedCacheKey, null);
                Craft::$app->cache->set($currentGenerationsCacheKey, []);
            }
        });


    }

}
