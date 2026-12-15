<?php

namespace modules\midcitycommerce\services;

use Craft;
use craft\db\Query;
use craft\helpers\ArrayHelper;
use craft\helpers\DateTimeHelper;
use InvalidArgumentException;
use modules\customapi\elements\Product;
use modules\eclipse\services\EclipseService;
use modules\eclipse\services\ProductsService;
use modules\midcitycommerce\db\Table;
use modules\midcitycommerce\models\LineItem;
use modules\midcitycommerce\elements\Order;
use modules\midcitycommerce\models\OrderGeneration;
use modules\midcitycommerce\records\LineItem as LineItemRecord;
use Throwable;
use yii\base\Component;
use yii\base\Exception;



/**
 * @property-read ProductsService $productsService
 */
class LineItemService extends Component
{

    /**
     * @var array
     */
    private $_lineItemsByOrderId = [];

    /**
     * @var array
     */
    private $_lineItemsByGeneration = [];

    /**
     * @var array
     */
    private $_productsByProdId = [];

    /**
     * @var array
     */
    private $_eclipseProductDataById = [];

    /**
     * @var ProductsService
     */
    private $_productsService;


    public function getAllLineItemsByOrderId($orderId): array
    {

        if (!isset($this->_lineItemsByOrderId[$orderId])) {
            $results = $this->_createLineItemQuery()
                ->where(['orderId' => $orderId])
                ->orderBy('generationId, lineId')
                ->all();

            $this->_lineItemsByOrderId[$orderId] = [];

            foreach ($results as $result) {
                $lineItem = new LineItem($result);
                $this->_lineItemsByOrderId[$orderId][] = $lineItem;
            }
        }

        return $this->_lineItemsByOrderId[$orderId];

    }

    public function getAllLineItemsByEclipseOid($eclipseOid): array
    {

            $results = $this->_createLineItemQuery()
                ->where(['eclipseOid' => $eclipseOid])
                ->orderBy('generationId, lineId')
                ->all();

            $lineItems = [];
            foreach ($results as $result) {
                $lineItems[] = new LineItem($result);
            }

            return $lineItems;

    }


    /**
     * Get line items base on a generation query
     * @param   OrderGeneration $generation
     */
    public function getAllLineItemsByGeneration(OrderGeneration $generation): array
    {

        if (!isset($this->_lineItemsByGeneration[$generation->id])) {
            $results = $this->_createLineItemQuery()
                ->where([
                    'eclipseOid' => $generation->eclipseOid,
                    'generationId' => $generation->generationId
                ])
                ->orderBy('generationId, lineId')
                ->all();

            $this->_lineItemsByGeneration[$generation->id] = [];

            foreach ($results as $result) {
                $lineItem = new LineItem($result);
                $this->_lineItemsByGeneration[$generation->id][] = $lineItem;
            }
        }

        return $this->_lineItemsByGeneration[$generation->id];

    }


    /**
     * Save a line item.
     *
     * @param LineItem $lineItem The line item to save.
     * @param LineItem $previousRecord The previous line item record to save over (optional)
     * @param bool $runValidation Whether the Line Item should be validated.
     * @return bool
     * @throws Throwable
     */
    public function saveLineItem(LineItem $lineItem,  ?LineItemRecord $previousRecord = null, bool $runValidation = true): bool
    {
        $isNewLineItem = !$previousRecord && !$lineItem->id;

        if ($isNewLineItem) {
            $lineItemRecord = new LineItemRecord();
        } else if ($previousRecord) {
            $lineItemRecord = $previousRecord;
        } else {
            $lineItemRecord = LineItemRecord::findOne($lineItem->id);

            if (!$lineItemRecord) {
                throw new Exception(Craft::t('commerce', 'No line item exists with the ID “{id}”',
                    ['id' => $lineItem->id]));
            }
        }


        // if ($runValidation && !$lineItem->validate()) {
        //     Craft::info('Line item not saved due to validation error.', __METHOD__);
        //     return false;
        // }


        // Set Line Item Fields

        $lineItemRecord->orderId = $lineItem->orderId;
        $lineItemRecord->eclipseOid = $lineItem->eclipseOid;
        $lineItemRecord->generationId = $lineItem->generationId;
        $lineItemRecord->lineId = $lineItem->lineId;
        $lineItemRecord->itemId = $lineItem->itemId;
        $lineItemRecord->productId = $lineItem->productId;
        $lineItemRecord->modelNumber = $lineItem->modelNumber;
        $lineItemRecord->description = $lineItem->description;
        $lineItemRecord->unit = $lineItem->unit;
        $lineItemRecord->unitQty = $lineItem->unitQty;
        $lineItemRecord->price = $lineItem->price;
        $lineItemRecord->qty = $lineItem->qty;
        $lineItemRecord->qtyShipped = $lineItem->qtyShipped ?? 0;
        $lineItemRecord->total = $lineItem->total;
        $lineItemRecord->note = $lineItem->note;
        $lineItemRecord->isOpen = $lineItem->isOpen ?? false;
        $lineItemRecord->setSerialNumbers($lineItem->serialNumbers);

        // $lineItemRecord->dateCreated = $lineItem->dateCreated;
        // $lineItemRecord->dateUpdated = $lineItem->dateUpdated;

        if (!$lineItem->hasErrors()) {
            $db = Craft::$app->getDb();
            $transaction = $db->beginTransaction();

            try {
                $success = $lineItemRecord->save(false);

                if ($success) {
                    $dateCreated = DateTimeHelper::toDateTime($lineItemRecord->dateCreated);
                    $dateUpdated = DateTimeHelper::toDateTime($lineItemRecord->dateUpdated);
                    $lineItem->dateCreated = $dateCreated;
                    $lineItem->dateUpdated = $dateUpdated;

                    if ($isNewLineItem) {
                        $lineItem->id = $lineItemRecord->id;
                    }

                    $transaction->commit();
                }
            } catch (Throwable $e) {
                $transaction->rollBack();
                throw $e;
            }

            // if ($success && $this->hasEventHandlers(self::EVENT_AFTER_SAVE_LINE_ITEM)) {
            //     $this->trigger(self::EVENT_AFTER_SAVE_LINE_ITEM, new LineItemEvent([
            //         'lineItem' => $lineItem,
            //         'isNew' => $isNewLineItem,
            //     ]));
            // }

            // Clear cache on save
            if (isset($this->_lineItemsByOrderId[$lineItem->orderId])) {
                unset($this->_lineItemsByOrderId[$lineItem->orderId]);
            }
            if (isset($this->_lineItemsByGeneration[$lineItem->generation?->id])) {
                unset($this->_lineItemsByGeneration[$lineItem->generation?->id]);
            }

            return $success;
        }

        return false;
    }

    /**
     * Get a line item by its ID.
     *
     * @param int $id the line item ID
     * @return LineItem|null Line item or null, if not found.
     */
    public function getLineItemById($id): ?LineItem
    {
        $result = $this->_createLineItemQuery()
            ->where(['id' => $id])
            ->one();

        if ($result) {
            $lineItem = new LineItem($result);
            // $lineItem->typecastAttributes();
            return $lineItem;
        }

        return null;
    }

    /**
     * Create a line item.
     *
     * @param int|null $orderId The order ID the line item is associated with
     * @param int $itemId The ID of the item the line item represents
     * @param float $price The price to set on the line item (per box or whatever unit is assigned) //todo check
     * @param int $qty The quantity to set on the line item
     * @param string $note The note on the line item
     * @param Order|null $order Optional, lets the line item created have the right order object assigned to it in memory. You will still need to supply the $orderId param.
     * @return LineItem
     * @throws \Exception
     */
    public function createLineItem(
        ?int $orderId,
        int $itemId,
        float $price,
        int $qty = 1,
        ?object $pricing_uom = null,
        string $note = '',
        ?Order $order = null
    ): LineItem
    {
        // Find Elements
        /** @var Product|null $item */
        $item = Product::find()
            ->id($itemId)
            ->status(null)
            ->cache()
            ->one();

        if (!$item) {
            throw new InvalidArgumentException('Invalid purchasable ID');
        }

        if (!$pricing_uom) {
            $pricing_uom = Product::getFirstAvailablePricingUnit($item);
        }

        // TODO - enforce increment?

        $lineItem = new LineItem();
        $lineItem->price = $price;
        $lineItem->qty = $qty;
        $lineItem->unit = $pricing_uom->um ?? 'ea';
        $lineItem->unitQty = $pricing_uom->qty ?? 1;
        $lineItem->note = $note;

        if ($order == null) {
            $order = Order::find()
            ->id($orderId)
            ->one();
        }
        $lineItem->setOrder($order);

        $lineItem->setItem($item);
        $lineItem->populateFromItem($item);

        return $lineItem;
    }

    
    /**
     * Create a line item.
     * A single Eclipse Line Item may be listed with multiple generations. Craft would interpret this as MULTIPLE line items,
     * so the created line item(s) are returned as an array
     *
     * @param object        $data   The raw line data from eclipse
     * @param Order|string  $order  Provide either the order object or the eclipseOid to attach line item to the correct order
     * @return LineItem[]
     * @throws \Exception
     */
    public function createLineItemFromEclipseData(object $data, Order|string $order): array {
        // array to hold new items
        $newLineItems = [];

        // find order if provided data is order ID
        if ( !($order instanceof Order) ) {
            $order = Order::find()
            ->eclipseOid($order)
            ->one();
        }

        // Find Elements
        $item = $this->_productsByProdId[$data->productId]
            ?? Product::find()
                ->productId($data->productId)
                ->status(null)
                ->cache()
                ->one();


    
        /**
         * Eclipse doesn't send unit quantity information. EX. 'ea' or 'ft' have unit quantities of 1, but a 'box'
         * could have a unit quantity of 12 (or any number)
         * 
         * We can get $totalQty from the eclipse data
         * $qty = round($totalQty / $unitQty)
         * 
         * First, let's save ourselves a bunch of eclipse queries by assuming that 'ea' and 'ft' have unit quantities of 1
         * 
         */

        $totalQty = $data->orderQty;
        $unitQty = 1; //default

        if ($item) {
            // parse qty and uom from craft product and imported data
            $uom = Product::getFirstAvailablePricingUnit($item, $data->displayUom);
            $unitQty = $uom?->qty ?? 1;

        } else {
            // if no item found, create one
            // UPDATED May 2024 - don't import new products anymore. Create without an itemId
            // $item = $this->productsService->importNewProduct($data->productId);
            $es = new EclipseService();

            if ( !($productData = $this->_getEclipseDataForProduct($data->productId)) ) {
                $eclipseData = $es->productSearch([$data->productId], 1, true);
                $productData = $eclipseData?->results[0] ?? null;

                $this->setProductDataCache($data->productId, $productData);
            }

            // if (!$productData) return null;
            
            // get sanitized title
            if (trim($productData?->description)) {
                $productTitle = $productData->description;
                $productTitle = str_replace(['\n', '\r'], '', $productTitle);
                $productTitle = mb_substr($productTitle, 0, 255, 'UTF-8');
            } else {
                $productTitle = (string)$data->productId;
            }

            // get unit qty information
            $unitQty = 1; //default
            foreach($productData?->uoms ?? [] as $uom) {
                if ($uom->uom != $data->displayUom) continue;

                // found matching uom on product
                $unitQty = $uom->uomQty;
                break;
            }
        }
        
        $qty = round( $totalQty / $unitQty );
        

        // loop through generations and create line items for each
        foreach($data->generations as $gen) {
            $shippedQty = !empty($gen->stockQty) ? $gen->stockQty : ($gen->nonstockQty ?? $totalQty);
            $shippedQty = round( $shippedQty / $unitQty );
    
            $lineItem = new LineItem();
            $lineItem->generationId = $gen->generationId;
            $lineItem->lineId = $data->lineId;
            $lineItem->unit = $data->displayUom;
            $lineItem->unitQty = $unitQty;
            $lineItem->price = $gen->price->value * $unitQty;
            $lineItem->qty = $qty;
            $lineItem->qtyShipped = $shippedQty; // TODO where is shipped qty stored?
    
            $lineItem->isOpen = $data->isOpen ?? false;
    
            $lineItem->note = join('\n', array_map(fn($each) => $each->comment, $data->comments));
            $lineItem->eclipseOid = $order->eclipseOid;
    
            $lineItem->setOrder($order);
    
    
            if ($item) {
                $lineItem->setItem($item);
                $lineItem->populateFromItem($item);
            } else {
                $lineItem->productId = $data->productId;
                $lineItem->description = $productTitle;
                $lineItem->modelNumber = $productData?->catalogNumber ?? '';
            }

            $lineItem->setSerialNumbers($gen->serialNumbers ?? []);

            $newLineItems[] = $lineItem;
        }


        return $newLineItems;

    }

    /**
     * Preload craft products and eclipse product data for a list of product IDs
     * @param   array   $productIds
     */
    public function preloadProducts(array $productIds) {
        $this->loadProductsFromCraft($productIds);
        $this->loadEclipseDataForProducts($productIds);
    }

    /**
     * Preload Craft product entries based on a list of products
     * @param   array   $productIds
     */
    public function loadProductsFromCraft(array $productIds) {
        $products = Product::find()
            ->productId($productIds)
            ->all();

        // serialize
        foreach($products as $product) {
            $this->_productsByProdId[$product->productId] = $product;
        }
    }

    public function clearProductData() {
        foreach($this->_productsByProdId as $id => $prod) {
            unset($this->_productsByProdId[$id]);
        }
        $this->_productsByProdId = [];
        gc_collect_cycles();
    }

    /**
     * Preload eclipse data for a list of products
     * @param   array   $productIds
     * @return  bool    success (true/false)
     */
    public function loadEclipseDataForProducts(array $productIds): bool {

        // check for any missing products
        $missingProductIds = array_filter($productIds, function($prodId) {
            return empty($this->_productsByProdId[$prodId]) && !$this->getProductDataCache($prodId);
        });
        if (!$missingProductIds) return true;


        $es = new EclipseService();
        $eclipseData = $es->productSearch($missingProductIds, count($missingProductIds));

        if (!$eclipseData?->results) return false;

        foreach($eclipseData?->results as $productData) {
            if (!$productData || !$productData?->id) continue;

            $productId = $productData->id;

            // store internally
            $this->_eclipseProductDataById[$productId] = $productData;

            // also cache for future use
            $this->setProductDataCache($productId, $productData);
        }

        return true;       
    }



    /**
     * Deletes all line items associated with an order, per the order's ID.
     *
     * @param int $orderId the order's ID
     * @return bool whether any line items were deleted
     */
    public function deleteAllLineItemsByOrderId(int $orderId): bool
    {
        return (bool)LineItemRecord::deleteAll(['orderId' => $orderId]);
    }

    /**
     * @param array|Order[] $orders
     * @return Order[]
     */
    public function eagerLoadLineItemsForOrders(array &$orders, bool $withProductResource = false)
    {
        $orderIds = ArrayHelper::getColumn($orders, 'id');
        $lineItemsResults = $this->_createLineItemQuery()
            ->andWhere(['orderId' => $orderIds])
            ->orderBy('generationId, lineId')
            ->all();

        $lineItems = [];

        foreach ($lineItemsResults as $result) {
            $lineItem = new LineItem($result);
            if ($withProductResource) $lineItem->loadProductResource();
            // $lineItem->typecastAttributes();
            $lineItems[$lineItem->orderId] = $lineItems[$lineItem->orderId] ?? [];
            $lineItems[$lineItem->orderId][] = $lineItem;
        }

        foreach ($orders as $key => $order) {
            if (isset($lineItems[$order->id])) {
                $order->setLineItems($lineItems[$order->id]);
                $orders[$key] = $order;
            }
            $order->lineItemsDidLoad = true;
        }

        return $orders;
    }


    /**
     * @param array|OrderGeneration[] $generations
     * @return OrderGeneration[]
     */
    public function eagerLoadLineItemsForGenerations(array &$generations, bool $withProductResource = false)
    {
        $generationIds = ArrayHelper::getColumn($generations, 'eclipseOid');
        $lineItemsResults = $this->_createLineItemQuery()
            ->andWhere(['eclipseOid' => $generationIds])
            ->orderBy('generationId, lineId')
            ->all();

        $lineItems = [];

        foreach ($lineItemsResults as $result) {
            $lineItem = new LineItem($result);
            if ($withProductResource) $lineItem->loadProductResource();

            // ensure keys for order and generation id are set
            if (!isset($lineItems[$lineItem->eclipseOid])) $lineItems[$lineItem->eclipseOid] = [];
            if (!isset($lineItems[$lineItem->eclipseOid][$lineItem->generationId])) $lineItems[$lineItem->eclipseOid][$lineItem->generationId] = [];

            $lineItems[$lineItem->eclipseOid][$lineItem->generationId][] = $lineItem;
        }

        foreach ($generations as $key => $generation) {
            if (isset($lineItems[$generation->eclipseOid][$generation->generationId])) {
                $generation->setLineItems($lineItems[$generation->eclipseOid][$generation->generationId]);
                $generations[$key] = $generation;
            }
        }

        return $generations;
    }


    /**
     * @return ProductsService
     */
    public function getProductsService(): ProductsService {
        if (!$this->_productsService) {
            $this->_productsService = new ProductsService();
        }

        return $this->_productsService;
    }
    


    /**
     * @param LineItem[] $lineItems
     */
    public static function countSerialNumbersOnLineItems(array $lineItems): int
    {
        $total = 0;

        foreach ($lineItems as $lineItem) {
            $total += count($lineItem->serialNumbers ?? []);
        }

        return $total;
    }

    /**
     * Returns a Query object prepped for retrieving line items.
     *
     * @return Query The query object.
     */
    private function _createLineItemQuery(): Query
    {
        return (new Query())->from(Table::LINEITEMS);
    }


    /**
     * Get product data cache
     * @var     int $productId
     * @return  ?object
     */
    private function getProductDataCache(int $productId): ?object {
        $key = $this->_getProductDataCacheKey($productId);

        $results = Craft::$app->cache->get($key);
        if (!$results) return null;

        return $results;
    }

    /**
     * Store product data from eclipse in cache
     * @var     int     $productId
     * @var     ?object $data       If data is empty or null, it will not be cached
     * @return  bool
     */
    private function setProductDataCache(int $productId, ?object $data): bool {
        if (!$data) return false;

        // duration in seconds: 24 hours
        $cacheDuration = 60 * 60 * 24;

        Craft::$app->cache->set($this->_getProductDataCacheKey($productId), $data, $cacheDuration );
        return true;
    }

    private function _getProductDataCacheKey(int $productId): string {
        return "line_item_service_product_data_mc_$productId";
    }

    /**
     * Get eclipse data - first check internally, then query eclipse
     * @param   int $productId
     */
    private function _getEclipseDataForProduct(int $productId): ?object {
        $productData = $this->_eclipseProductDataById[$productId] ?? $this->getProductDataCache($productId);
        return $productData;
    }
}
