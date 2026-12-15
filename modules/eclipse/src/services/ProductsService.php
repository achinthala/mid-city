<?php

namespace modules\eclipse\services;

use Craft;
use craft\elements\Entry;
use yii\base\Component;
use modules\customapi\elements\Product;
use modules\customeraccounts\elements\CustomerAccount;
use modules\eclipse\EclipseModule;
use modules\eclipse\services\EclipseService;
use modules\midcitycommerce\helpers\UserHelper;

/**
 * @property    EclipseService  $eclipseService
 */
class ProductsService extends Component
{

    // product cache duration in seconds
    const PRODUCT_CACHE_DURATION = 60 * 60;

    /**
     * @var EclipseService $eclipseService
     */
    private $_eclipseService;

    public function getEclipseService(): EclipseService {
        if (!$this->_eclipseService) {
            $this->_eclipseService = new EclipseService();
        }

        return $this->_eclipseService;
    }

    /**
     * Load product data, first from cache then from eclipse
     *
     * @param array $productIds The Product IDs to query for
     * @param array $loadDataKeys       [optional] What types of data to load (options include 'price' and 'qty', defaults to all)
     * @param bool  $useCache   [optional] Whether to check cache for product data first (default = true)
     * @return array
     */
    public function loadProducts(
        array $productIds,
        array $loadDataKeys = ['price', 'qty'],
        bool $useCache = true
    ): array {

        //=== filter list by product access ===//
        $productIdsFilteredByAccess = $productIds;
        $currentAccount = UserHelper::currentAccount();
        if ($currentAccount?->restrictProductAccess) {
            $productIdsFilteredByAccess = Product::find()
                ->productId($productIds)
                ->filterRestrictedAccess()
                ->select('productId')
                ->column();
        }
        //======================================//


        $productData = (object)[];

        $priceIdsToQuery = [];
        $stockIdsToQuery = [];

        if ($useCache) {

            // load product cache from each id
            $productData = $this->getProductCache($productIds);

            // loop through product ids, and find any missing properties we need to query
            foreach($productIds as $prodId) {
                // send request to eclipse for any missing information
                if (!isset($productData->{$prodId}['qty'])) $stockIdsToQuery[] = $prodId;
                if (!isset($productData->{$prodId}['price'])) $priceIdsToQuery[] = $prodId;
            }

        } else {
            $priceIdsToQuery = $productIds;
            $stockIdsToQuery = $productIds;
        }

        try {
            // MC-88: price + stock mass calls run concurrently in one batch (previously one after the other,
            // so their times added up, ~11s for 50 products). Same two Eclipse requests, no extra ERP load.
            $massData = $this->eclipseService->getProductPricesAndInventoriesMass(
                in_array('price', $loadDataKeys) ? $priceIdsToQuery : [],
                in_array('qty', $loadDataKeys) ? $stockIdsToQuery : []
            );
            $queriedPriceData = $massData['prices'];
            $queriedInventoryData = $massData['inventories'];

            // loop through queried stock data and add to product data
            foreach($queriedInventoryData as $prod) {
                if (isset($prod->errors)) continue;
                if (!isset($productData->{$prod->productId})) $productData->{$prod->productId} = [];
                $productData->{$prod->productId}['qty'] = $prod;
                $this->setProductQtyCache($prod->productId, $prod);
            }

            // loop through queried price data and add to product data
            foreach($queriedPriceData as $prod) {
                if (!isset($productData->{$prod->productId})) $productData->{$prod->productId} = [];
                $productData->{$prod->productId}['price'] = $prod;
                $this->setProductPriceCache($prod->productId, $prod);
            }
    
            // $this->setProductCache($queriedEntries, $loadDataKeys);
        } catch(\Exception $e) {
            EclipseModule::log("Error loading product data:");
            EclipseModule::log($e->getMessage());
            $queriedEntries = [];
        }

        $returnData = [];
        $listingMetaByProductId = $this->listingMetaByProductId($productIds);
        foreach($productData as $prodId => $data) {
            if (!$data) continue;
            // filter by product access

            if (!in_array($prodId, $productIdsFilteredByAccess)) {
                // no access - remove price/stock data
                $data['price'] = null;
            }

            $meta = $listingMetaByProductId[(string) $prodId] ?? null;
            $returnData[] = $this->productPriceAndInventoryResource(
                $data,
                $meta['nonstock'] ?? false,
                $meta['uoms'] ?? null
            );
        }

        return $returnData;
    }

    /**
     * Craft listing fields keyed by Eclipse productId (string): nonstock + uoms for ProductCard.
     *
     * @param array $productIds
     * @return array<string, array{nonstock: bool, uoms: list<array>}>
     */
    private function listingMetaByProductId(array $productIds): array
    {
        $ids = array_values(array_filter(array_map('strval', $productIds), static fn($id) => $id !== ''));
        if (!count($ids)) {
            return [];
        }

        $map = [];
        /** @var Product[] $products */
        $products = Product::find()
            ->productId($ids)
            ->status(null)
            ->with(['pricingUnits'])
            ->all();

        foreach ($products as $product) {
            if ($product->productId === null || $product->productId === '') {
                continue;
            }
            $map[(string) $product->productId] = [
                'nonstock' => (bool) $product->isNonStock,
                'uoms' => $this->formatUomsForListing($product),
            ];
        }

        return $map;
    }

    /**
     * Same shape as ProductSearch `/api/products` uoms (ProductCard uses `[0]` only).
     *
     * @return list<array{label: string, value: array{um: string, qty: int, increment: int}}>
     */
    private function formatUomsForListing(Product $product): array
    {
        try {
            $units = Product::getAvailablePricingUnits($product);
        } catch (\Throwable $e) {
            $units = Product::DEFAULT_UOMS;
        }

        if (!is_array($units) || $units === []) {
            $units = Product::DEFAULT_UOMS;
        }

        $mapped = [];
        foreach ($units as $unit) {
            if (is_array($unit) || $unit instanceof \ArrayAccess) {
                $um = (string) ($unit['unit'] ?? 'ea');
                $qty = (int) ($unit['qty'] ?? 1);
                $increment = (int) ($unit['increment'] ?? 1);
            } elseif (is_object($unit)) {
                $um = (string) ($unit->unit ?? 'ea');
                $qty = (int) ($unit->qty ?? 1);
                $increment = (int) ($unit->increment ?? 1);
            } else {
                continue;
            }
            if ($qty < 1) {
                $qty = 1;
            }
            if ($increment < 1) {
                $increment = 1;
            }
            $mapped[] = [
                'label' => $um . ' (' . $qty . ')',
                'value' => [
                    'um' => $um,
                    'qty' => $qty,
                    'increment' => $increment,
                ],
            ];
        }

        if ($mapped === []) {
            $mapped[] = [
                'label' => 'ea (1)',
                'value' => [
                    'um' => 'ea',
                    'qty' => 1,
                    'increment' => 1,
                ],
            ];
        }

        return $mapped;
    }



    // Cache Methods

    public function getProductCache(array $ids): object {

        if (!count($ids)) return (object)[];
        $customerId = $this->_customerId();

        $data = (object)[];

        foreach($ids as $id) {
            $qty = Craft::$app->cache->get($this->_productQtyKey($id));
            $price = Craft::$app->cache->get($this->_productPriceKey($id, $customerId));

            $productData = [];
            if ($qty !== false) $productData['qty'] = $qty;
            if ($price !== false) $productData['price'] = $price;

            $data->{$id} = $productData;
        }

        return $data;
    }

    /**
     * @param   int     $productId
     * @param   object  $data
     */
    public function setProductQtyCache(int $productId, object $data) {        
        Craft::$app->cache->set( $this->_productQtyKey($productId), $data, ProductsService::PRODUCT_CACHE_DURATION );
    }

    /**
    /**
     * @param   int     $productId
     * @param   object  $data
     */
    public function setProductPriceCache(int $productId, object $data) {
        $customerId = $this->_customerId();
        Craft::$app->cache->set( $this->_productPriceKey($productId, $customerId), $data, ProductsService::PRODUCT_CACHE_DURATION );
    }

    // if (isset($result->errors))

    // /**
    //  * @param   array   $products
    //  * @param   array   $dataKeys
    //  */
    // public function setProductCache(array $products, array $dataKeys = ['price', 'qty']): bool {

    //     if (!count($products)) return false;

    //     $customerId = $this->_customerId();

    //     foreach($products as $product) {
    //         if ($this->_getQtyData($product) && in_array('qty', $dataKeys)) {
    //             Craft::$app->cache->set( $this->_productQtyKey($product['productId']), $this->_getQtyData($product), ProductsService::PRODUCT_CACHE_DURATION );
    //         }
    //         if ($this->_getPriceData($product) && $customerId && in_array('price', $dataKeys)) {
    //             Craft::$app->cache->set( $this->_productPriceKey($product['productId'], $customerId), $this->_getPriceData($product), ProductsService::PRODUCT_CACHE_DURATION );
    //         }
    //     }

    //     return true;
    // }

    /**
     * @param   int         $productId
     * @param   int|null    $customerId     optional - if not provided, will clear for all customers
     */
    public function clearProductPriceCache(int $productId, ?int $customerId = null) {
        if ($customerId) {
            $customerIDs = [$customerId];
        } else {
            EclipseModule::log('oops, clearing product price cache for ALL accounts');
            $customerIDs = CustomerAccount::find()
                ->select('eclipse_id')
                ->asArray()
                ->column();
        }
        
        foreach($customerIDs as $customerId) {
            Craft::$app->cache->set( $this->_productPriceKey($productId, $customerId), null, 1);
        }
    }

    /**
     * Validate that a product ID is not already being used. Must provide the current entry ID to exclude from search.
     * @param int $productId eclipse product ID
     * @param ?int $entryId required for existing product entries
     * @return ?string the title of the existing product entry that has this product ID.
     */
    public function productIdExists(int $productId, ?int $entryId = null): ?string {
        $exists = Product::find()
            ->productId($productId);
        
        if ($entryId) {
            $exists->id('not ' . $entryId);
        }

        $exists = $exists->cache()->one();

        return $exists?->title;
    }

    /**
     * @param   array  $data
     * @param   bool|null $nonstock
     * @param   list<array>|null $uoms ProductSearch-shaped uoms for InstantSearch ProductCard
     * @return  array
     */
    public function productPriceAndInventoryResource(array $data, ?bool $nonstock = null, ?array $uoms = null): array {
        $priceData = $data['price'] ?? [];
        $stockData = $data['qty'] ?? [];

        $data = (object)array_merge((array)$priceData, (array)$stockData);

        if (isset($data->productUnitPrice->value)) {
            $price = ceil((float)$data->productUnitPrice->value * 100) / 100; //round up to nearest cent
            $formattedPrice = number_format($price, 2);
        } else {
            // fallback if we did not get pricing data (product may be restricted)
            $price = "N/A";
            $formattedPrice = "--";
        }

        $unit = strtolower($data->pricingUOM ?? "ea");

        $stockIsFormatted = $data->stockIsFormatted ?? false;
        $resource = [
            'productId' => $data->productId,
            'unit' => $unit,
            'total' => $data->totalWarehouseQty ?? 0,
            'price' => $price,
            'priceString' => "$$formattedPrice/$unit",
            'branches' => $stockIsFormatted ? $data->stockInfo : $this->eclipseService->formatBranchQtyResult($data->stockInfo ?? $data->branchAvailableQuantity ?? []),
            // Craft isNonStock — InstantSearch ProductCard uses this for "No Longer Available"
            'nonstock' => (bool) $nonstock,
        ];

        if (is_array($uoms) && $uoms !== []) {
            $resource['uoms'] = $uoms;
        }

        return $resource;
    }


    /**
     * Create a new craft entry for a product by importing eclipse product data for a productId
     * @param   int $productId
     * @return  ?Product
     */
    public function importNewProduct(int $productId): ?Product {
        EclipseModule::log("importing new product: $productId");
        if (Product::find()->productId($productId)->one()) {
            EclipseModule::log("ERROR: An entry with product ID $productId already exists");
            throw new \Exception("An entry with product ID $productId already exists");
        }

        $eclipseData = $this->eclipseService->productSearch([$productId]);
        $productData = $eclipseData?->results[0] ?? null;

        if (!$productData) return null;
        
        // get sanitized title
        if (trim($productData->description)) {
            $productTitle = $productData->description;
            $productTitle = str_replace(['\n', '\r'], '', $productTitle);
            $productTitle = mb_substr($productTitle, 0, 255, 'UTF-8');
            EclipseModule::log("sanitized title: $productTitle");
        } else {
            $productTitle = (string)$productId;
        }
            
        $item = new Product([
            'enabled' => false,
            'title' => $productTitle,
            'productId' => $productId,
            'upc' => $productData->upc,
            'modelNumber' => $productData->catalogNumber,
        ]);

        if ( !Craft::$app->elements->saveElement($item) ) {
            return null;
        }

        // create uoms
        $field = Craft::$app->fields->getFieldByHandle('pricingUnits');
        $uomEntryType = Craft::$app->entries->getEntryTypeByHandle('pricingUnitsBlock');
        $typeId = $uomEntryType->id;

        // loop through uoms
        foreach($productData->uoms as $uom) {
            // create new pricing block entry
            $block = new Entry();
            $block->typeId = $typeId;
            $block->setOwner($item);
            $block->fieldId = $field->id;

            $block->setFieldValue('unit', $uom->uom);
            $block->setFieldValue('qty', $uom->uomQty);

            Craft::$app->elements->saveElement($block);
        }

        return $item;
    }



    // Private Methods
    // =========================================================================

    private function _customerId(): ?Int {
        return UserHelper::currentAccount()?->eclipse_id;
    }

    private function _productQtyKey($id): String {
        return "eclipse_product_$id" . "_qty";
    }

    private function _productPriceKey($id, $customerId): String {
        return "eclipse_product_$id" . "_price_$customerId";
    }

    private function _getQtyData($data): ?object {
        // check data structure
        if (!isset($data['total']) || !isset($data['branches'])) return null;

        foreach ($data['branches'] as $branch) {
            if (!isset($branch['name']) || !isset($branch['qty'])) return null;
        }

        return (object)[
            'total' => $data['total'],
            'branches' => $data['branches'],
        ];
    }

    private function _getPriceData($data): ?object {
        // check data structure
        if (!isset($data['price']) || !isset($data['priceString'])) return null;

        return (object)[
            'price' => $data['price'],
            'priceString' => $data['priceString'],
            'unit' => $data['unit'],
        ];
    }
}