<?php
    
namespace modules\midcitycommerce\models;

use Craft;
use craft\base\Model;
use craft\elements\Entry;
use craft\elements\User;
use modules\customapi\elements\Product;
use modules\customapi\services\ProductsService;
use modules\eclipse\services\ProductsService as EclipseProductsService;
use modules\midcitycommerce\elements\Order;
use modules\midcitycommerce\helpers\BuyLineHelper;
use modules\midcitycommerce\helpers\UserHelper;
use modules\midcitycommerce\services\OrderService;
use modules\midcitycommerce\services\TaxRateService;

/**
 * Cart model representing a cart associated to a user
 *
 * @property User $user
 * @property object $productErrors
 * @property array $items
 * @property Product[] $products
 * @property array $rows
 * @property int $itemCount
 * @property bool $isTaxable
 * @property ?array $removedItems
 * @property ProductsService $productsService
 * @property EclipseProductsService $epService
 * @property-read   float   $taxRate
 * @property-read   bool    $isTaxExempt
 * @property-read   bool    $isEmpty
 * @property-read   bool    $requireEquipmentCompatibilityVerification
 */

 class Cart extends Model {

    const ERROR_CODE_PRODUCT_NOT_FOUND = 'product not found';
    const ERROR_CODE_PRODUCT_REMOVED = 'product removed from cart';
    const ERROR_CODE_RESTRICTED = 'restricted';
    const ERROR_CODE_NONSTOCK = 'non-stock';

    const HTTP_ERROR_CODES = [
        'product not found' => 404,
        'restricted' => 401,
    ];



    /**
     * @var int User ID
     */
    public $userId;

    /**
     * @var string  flashMessage
     */
    public $flashMessage;


    /**
     * @var User user
     */
    private $_user;


    /**
     * @var Array items
     */
    private $_items;

    /**
     * @var Array rows
     */
    private $_rows;

    /**
     * @var ?bool requireEquipmentCompatibilityVerification
     */
    private $_requireEquipmentCompatibilityVerification;

    /**
     * @var object productErrors
     */
    private $_productErrors;

    /**
     * @var bool taxable
     */
    private $_taxable = true;


    /**
     * @var array removedItems
     */
    private $_removedItems = [];

    /**
     * @var ProductsService productsService
     */
    private $_productsService;

    /**
     * @var EclipseProductsService epService
     */
    private $_epService;


    /**
     * @var Product[] products
     */
    private $_products;

    /**
     * @var object productData
     */
    private $_productData;


    /**
     * @param ?User $user - will default to current user if not provided
     */
    public function __construct(?User $user = null)
    {
        if ($user) {
            $this->_user = $user;
            $this->userId = $user->id;
        } else {
            $user = UserHelper::authUser();
            $this->userId = $user?->id;
            $this->_user = $user;
        }
    }

    /**
     * @return bool success
     */
    public function save(): bool {

        // cart data
        $this->user->cartData = json_encode($this->items);

        if ( Craft::$app->elements->saveElement($this->user) ) {
            return true;
        } else {
            return false;
        }
    }



    /**
     * @return User|null
     */
    public function getUser(): ?User
    {
        if (null === $this->_user) {
            // no user defined - find or set default

            if ((bool)$this->userId) {
                // has user ID but no user
                $this->_user = User::find()
                    ->id($this->userId)
                    ->one();
            } else {
                $user = UserHelper::authUser();
                $this->userId = $user?->id;
                $this->_user = $user;
            }
        }

        return $this->_user;
    }



    /**
     * @param User $user
     */
    public function setUser(User $user)
    {
        $this->userId = $user?->id;
        $this->_user = $user;
    }


    /**
     * @return array
     */
    public function getItems(): array
    {
        if (null === $this->_items) {

            // storing cart data in custom user field
            $data = $this->user->cartData;
            
            $this->_items = (array)(json_decode($data) ?? []);
        }

        return $this->_items;
    }



    /**
     * @param array $items
     */
    public function setItems(array $items)
    {
        $this->_items = array_values($items);
    }

    public function getIsEmpty(): bool {
        return !count($this->items);
    }


    public function getRequireEquipmentCompatibilityVerification(): bool {
        if (empty($this->_requireEquipmentCompatibilityVerification)) {

            // start by assuming false
            $this->_requireEquipmentCompatibilityVerification = false;
            
            // If ANY products in cart have a tag requiring verification, the result is TRUE

            // loop products
            foreach($this->products as $product) {

                // loop tags on product
                foreach($product->permissionTags->all() as $tag) {

                    // if any are true, stop the loops and just return
                    if ($tag->requireEquipmentCompatibilityVerification) {

                        // save for quick access next time
                        $this->_requireEquipmentCompatibilityVerification = true;
                        return true;
                    }
                }

            }

        }

        return $this->_requireEquipmentCompatibilityVerification;

    }



    /**
     * @return object
     */
    public function getProductErrors(): object
    {
        if (null === $this->_productErrors) {            
            $this->_productErrors = (object)[];
        }

        return $this->_productErrors;
    }

    /**
     * @param   int     $id     Craft Element ID for product
     * @return  array           Error Array (properties: 'error', 'message')
     */
    public function getProductErrorById(?int $id): array {
        if (!$id || empty($this->productErrors->{$id})) {
            return [
                'code' => Cart::ERROR_CODE_PRODUCT_NOT_FOUND,
                'message' => 'Product Not Found'
            ];
        }

        return $this->productErrors->{$id}[0];
    }


    /**
     * @param string    $id             Craft Element ID for product with error
     * @param string    $errorCode      Error code (flags are stored on the Cart class)
     * @param string    $errorMessage   Error message
     */
    public function addProductError(string $id, string $errorCode, string $errorMessage)
    {
        if (!isset($this->productErrors->{$id})) {
            $this->_productErrors->{$id} = [];
        }

        array_push($this->_productErrors->{$id}, [
            'code' => $errorCode,
            'message' => $errorMessage
        ]);
    }


    /**
     * @param Product[] $products
     */
    public function getProducts(): array
    {
        if (null == $this->_products) {

            $ids = array_map(fn($item) => $item->id, $this->items);

            // query db for all products once
            $this->_products = Product::find()
                ->id($ids)
                // ->status(null)
                ->with(['permissionTags', 'productFeaturedImage'])
                // ->cache()
                ->all();

        }

        return $this->_products;
    }

    /**
     * @return  object
     */
    public function getProductData(): object {

        if (null == $this->_productData) {

            $productIds = array_map(fn($prod) => $prod->productId, $this->products);

            // Load product stock
            $productData = $this->epService->loadProducts($productIds, ['qty', 'price'], true);
            
            // convert data to object for quick reference
            $data = (object)[];
            foreach($productData as $product) {
                $data->{$product['productId']} = (object)[
                    'price' => $product['price'],
                    'stock' => $product['total'],
                ];
            }

            $this->_productData = $data;
        }

        return $this->_productData;
    }

    public function getRows(): array {
        if ($this->_rows) return $this->_rows;

        $productStockAndPricing = $this->getProductData();

        $removeInvalidProductIds = [];
        $rows = [];
        $cartDidChange = false;

        foreach($this->items as $item) {
            // find product with matching id to cart item
            $product = $this->_getMatchingProductForCartItem($item->id);

            if (!$product) {
                // if no match exists, remove product from cart
                $removeInvalidProductIds[] = $item->id;
                $this->addProductError($item->id, self::ERROR_CODE_PRODUCT_REMOVED, ($item->title ?? $item->id) . ": Product could not be found.");

                continue;
            }

            if (!$this->_validateRow($item, $product)) {
                // error message will be added to cart already, but we need to track this for removal
                $removeInvalidProductIds[] = $item->id;
                continue;
            }

            // load stock and price from eclipse data
            $stock = $productStockAndPricing->{$product->productId}?->stock;
            $price = $productStockAndPricing->{$product->productId}?->price;
            
            // check if the price changed - if so, alert the user
            if ($price != $item->price) {
                $item->originalPrice = $item->originalPrice ?? $item->price;
                $item->price = $price;
                $cartDidChange = true;
            }

            // check cart pricing uom against product uoms
            // sync current product uoms and update existing cart data to match
            $pricingUom = (object)Product::getUomByName($product, $item->pricing_uom?->um);

            if (
                empty($item->pricing_uom)
                || $item->pricing_uom->um != $pricingUom->um
                || $item->pricing_uom->qty != $pricingUom->qty
                || $item->pricing_uom->increment != $pricingUom->increment
            ) {
                error_log('no uom or did not match');
                $item->pricing_uom = $pricingUom;
                $cartDidChange = true;
            }

            if ($item->qty % $item->pricing_uom->increment != 0) {
                $item->qty += ($item->pricing_uom->increment - $item->qty % $item->pricing_uom->increment);
                $cartDidChange = true;
            }


            $productResource = array_values(
                $this->productsService->productsResource([$product])
            )[0];

            // make sure strings are converted to floats, and empty values or "N/A" are not attempted to be parsed
            $priceValue = (float)$item->price;
            $priceOptions = $product->getPricesForUoms($priceValue);
            
            $selectedUnit = $item->pricing_uom?->um ?? 'ea';
            $pricePerUm = $priceOptions[$selectedUnit] ?? $item->price;

            $rows[] = (object)[
                'id' => $item->id,
                'qty' => $item->qty,
                'price' => $item->price,
                'price_per_um' => $pricePerUm,
                'price_options' => $priceOptions,
                'pricing_uom' => $item->pricing_uom,
                'product' => $productResource,
                'note' => $item->note ?? '',
                'stock' => $stock ?? null,
                'priceDidChange' => ($item->originalPrice ?? $item->price) != $item->price,
                'originalPrice' => $item->originalPrice ?? null,
            ];

        }

        // at least one price changed - update cart
        if ($cartDidChange) {
            $this->save();
        }
        

        // update cart to remove products that could not be found 
        if (count($removeInvalidProductIds)) {
            $this->updateItems(array_map(function($id) {
                return [
                    'id' => $id,
                    'qty' => 0,
                ];
            }, $removeInvalidProductIds));
        }

        $this->_rows = array_values(array_filter($rows, fn($row) => $row));
        return $this->_rows;
    }

    public function getEpService(): EclipseProductsService
    {
        if (!$this->_epService) {
            $this->_epService = new EclipseProductsService();
        }

        return $this->_epService;
    }

    public function getProductsService(): ProductsService
    {
        if (!$this->_productsService) {
            $this->_productsService = new ProductsService();
        }

        return $this->_productsService;
    }

    public function getIsTaxable(): bool {
        return $this->_taxable;
    }

    public function loadPreview(): bool {
        error_log('load preview');

        $user = $this->user;

        // Create Order
        $order = new Order([
            'user' => $user,
            'lineItems' => $this->rows,
            'customerPONumber' => "PREVIEW",
        ]);

        // submit order to eclipse
        $os = new OrderService();

        try {
            $results = $os->submitOrderToEclipse($order, true);
        } catch( \Exception $e) {

            // process load preview errors
            $eclipseResults = json_decode($e->getMessage());
            if (empty($eclipseResults->errors)) return false;

            foreach($eclipseResults->errors as $error) {
                $message = $error->message;
                if (!$message) continue;

                // NOTE: Eclipse error messages have "Minimum" misspelled as "Minium" - we need to account for this in our regex pattern, but support the correct spelling in case this is corrected in the future.
                $pattern = "/You are not authorized to Sell Below Minim?um Package Qty of (\d+).* for part (\d+)/";
                preg_match_all($pattern, $message, $matches, PREG_SET_ORDER);

                $productsToUpdate = [];

                foreach($matches as $match) {
                    // update qty in cart for product
                    $qty = $match[1];
                    $productId = $match[2];

                    // find product
                    $product = Product::find()
                        ->productId($productId)
                        ->one();
                    
                    if ($product) {
                        // add to list of cart updates
                        $productsToUpdate[] = [
                            'id' => $product->id,
                            'qty' => $qty,
                            'title' => $product->displayTitle
                        ];

                        // add increment value to product in CMS
                        
                        $field = Craft::$app->fields->getFieldByHandle('pricingUnits');
                        $uomBlocks = Entry::find()
                            ->field($field)
                            ->owner($product)
                            ->all();

                        foreach($uomBlocks as $block) {

                            if (($block->increment ?? 1) * ($block->qty ?? 1) >= $qty) continue;

                            $block->increment = ceil($qty / ($block->qty ?? 1));
                            Craft::$app->elements->saveElement($block);
                        }
                    }
                }

                if (count($productsToUpdate)) {
                    $this->updateItems($productsToUpdate);

                    $updates = array_map(fn($p) => "- " . $p['title'], $productsToUpdate);
                    $updatesMessage = join("<br>", $updates);

                    $this->flashMessage = "We encountered an error with your cart. The following products had invalid quantities which have been updated:<br>" . $updatesMessage;
                }
            }
            
            return false;
        }

        if (empty($results->generations[0])) {
            error_log("Could not load cart preview");
            return false;
        }


        // // set taxable based on total tax
        if ($results->generations[0]->taxTotal?->value == 0) {
            $this->_taxable = false;
        }

        //=== Update Item Prices ===//

        error_log('update item prices');

        // Serialize item prices by product ID
        $itemPrices = (object)[];
        foreach($results->lines ?? [] as $line) {
            $itemPrices->{$line->productId} = $line->generations[0]?->price?->value ?? null;
        }

        error_log(json_encode($itemPrices));

        // Organize product IDs with item IDs
        $productsByItem = [];
        foreach($this->products as $product) {
            $productsByItem[$product->id] = $product->productId;
        }
        
        $cartDidChange = false;
        $cartItems = $this->items;
        foreach($cartItems as $key => $item) {
            $productId = $productsByItem[$item->id] ?? null;

            // compare item price
            if ($productId && $item->price != $itemPrices->{$productId}) {
                $this->epService->clearProductPriceCache($productId, UserHelper::currentAccount()?->eclipse_id);

                // update price
                $cartItems[$key]->originalPrice = $cartItems[$key]->originalPrice ?? $cartItems[$key]->price;
                $cartItems[$key]->price = $itemPrices->{$productId};
                $cartItems[$key]->priceDidChange = true;
                $cartDidChange = true;
            }

        }

        // save cart if values changed
        if ($cartDidChange) {
            $this->items = $cartItems;
            $this->save();

            // clear rows to force cart re-load
            $this->_rows = null;
        }
        
        return true;
    }


    /**
     * @param array $items  each item should contain an "id" property. Additional supported properties include "qty" and "note"
     */
    public function updateItems(array $items): Cart {

        $cartItems = $this->items;

        // UPDATE CART CODE HERE
        foreach($items as $item) {
            $item = (object)$item;
            // require item id
            if (!$item->id) continue;

            // select qty and notes attributes
            $qty = max(floor($item->qty ?? 1), 0);
            $note = $item->note ?? '';

            // search for matching ID in cart
            $key = $this->_findInCart($item->id, $item->unit ?? null);

            if ($key >= 0) {
                // item found

                // update qty and uom
                if ($qty > 0) {
                    $cartItems[$key]->qty = $qty;
                    $cartItems[$key]->note = $note;
                    $cartItems[$key]->pricing_uom = $item->pricing_uom ?? $cartItems[$key]->pricing_uom ?? null;
                } else {
                    // if qty is 0, remove from cart
                    $cartItems[$key] = null;
                }
            }
        }

        // filter out null values
        $this->items = array_filter($cartItems, fn($item) => $item);

        if (!$this->save()) {
            throw new \Exception("Failed to update cart", 400);
        }

        return $this;
    }

    /**
     * @param array $item
     */
     public function addItem(array $item): Cart {

        $qty = floor($item['qty'] ?? 1);
        $id = $item['id'] ?? null;
        $unit = $item['unit'] ?? null;

        if ( !$this->_addCartLine($id, $qty, $unit) ) {
            $error = $this->getProductErrorById($id);
            $httpError = isset(Cart::HTTP_ERROR_CODES[$error['code']]) ? Cart::HTTP_ERROR_CODES[$error['code']] : 500;

            throw new \Exception($error['message'], $httpError);
        }

        $this->save();
        return $this;
    }

    /**
     * @param array $item
     */

     public function addMultipleById(array $ids): Cart {

        foreach($ids as $id) {
            $this->_addCartLine($id, 1);
        }

        $this->save();
        return $this;
    }



    /**
     * Add multiple items to cart by product ID and qty
     *
     * @param array $items array of objects with properties 'id' (craft product id), 'qty', and optional 'productId'
     * @return array return the user's updated cart
     */
    public function addMultipleItems(array $items): array {

        foreach ($items as $item) {
            $qty = $item['qty'] ?? 1;
            $unit = $item['unit'] ?? null;
            $note = $item['note'] ?? null;
            $this->_addCartLine($item['id'], $qty, $unit, $note);
        }

        $this->save();
        return $this->items;
    }

    public function empty(): Cart {
        $this->items = [];
        $this->save();
        return $this;
    }

    public function getItemCount(): int {
        
        $qty = array_reduce($this->items, function($sum, $line) {
            if (((object)$line->pricing_uom)?->um == 'ft') return $sum + 1;
            return $sum += $line->qty;
        }, 0);

        return $qty;
    }
    
    public function getRemovedItems(): ?array {
        if (!count($this->_removedItems)) return null;

        return $this->_removedItems;
    }

    public function setRemovedItems(array $items) {
        $this->_removedItems = array_unique(array_merge($this->_removedItems, $items));
    }


    /**
     * @return array
     */
    public function formatForApiResponse(): array {

        $return = [
            'item_count' => $this->itemCount,
            'items' => $this->items,
        ];

        if (count((array)$this->productErrors)) {
            $return['product_errors'] = $this->productErrors;
        }

        return $return;
    }

    /**
     * Reset originalPrice and priceDidChange attributes in all cart rows
     */
    public function clearPriceChangeNotification() {
        foreach($this->items as $item) {
            $item->originalPrice = null;
            unset($item->priceDidChange);
        }
        $this->save();
    }

    /**
     * @return  float
     */
    public function getTaxRate(): float {

        if ($this->isTaxExempt) return 0;
        
        $account = $this->user->customerAccount->one();
        $billingAddress = $account?->billingAddress;

        if (!$billingAddress) return 0;

        $address = [
            'city' => $billingAddress->city,
            'state' => $billingAddress->state,
            'zip' => $billingAddress->zip,
            'country' => $billingAddress->country,
        ];

        $trs = new TaxRateService();
        $taxRate = $trs->getTaxRate($address);

        return $taxRate;
    }

    /**
     * @return  float
     */
    public function getIsTaxExempt(): bool {
        return !$this->isTaxable;
    }


    /**************************** /
    / ===== PRIVATE METHODS ===== /
    /*****************************/

    /**
     * @param int $id
     */
    private function _findInCart(int $id, ?string $unit = null): int {
        foreach ($this->items as $i => $item) {
            if ($item->id == $id) {
                if (!$unit || $unit == ($item->pricing_uom?->um ?? null)) {
                    // found matching line!
                    return $i;
                }
            }
        }
        return -1;
    }


    /**
     * @param   int     $id         craft element ID of product
     * @param   int     $qty        quantity to add
     * @param   ?string $unit       [optional] - unit
     * @return  bool                success
     */
    private function _addCartLine(int $id, int $qty, ?string $unit = null, $note = null): bool {
        
        $items = $this->items;

        if ($qty < 0) throw new \Exception('cannot add a negative number of items', 400);
        if (!$id) throw new \Exception('product ID is required', 400);

        $index = $this->_findInCart($id, $unit);


        if ($index >= 0) {
            // item exists in cart, update qty
            $items[$index]->qty += $qty;

        } else {
            // item is not yet in cart - query price and add
                
            // Find Product by CRAFT ID
            /** @var Product|null $product */
            $product = Product::find()
                ->id($id)
                ->cache()
                ->one();
    
            if (!$product) {
                $this->addProductError($id, Cart::ERROR_CODE_PRODUCT_NOT_FOUND, 'Could not find Product with id: ' . $id);
                return false;
            }

            if ( !$this->_userCanAddProduct($product) ) {
                return false;
            }

            $productId = $product['productId'];

            // item is not yet in cart. Add, and confirm price
            $productInfo = $this->_getProduct($productId);

            if (is_string($productInfo->price)) return false;

            $uom = (object)Product::getUomByName($product, $unit);

            $items[] = (object)[
                'id' => $id,
                'title' => $product->displayTitle,
                'qty' => $qty,
                'price' => $productInfo->price,
                'pricing_uom' => $uom,
                'note' => $note ?? '',
                'originalPrice' => null,
            ];
        }

        $this->items = $items;
        return true;
    }


    /**
     * @param int $productId
     */
    private function _getProduct(int $productId): Object {

        $result = $this->epService->loadProducts([$productId])[0];

        if (!$result) { /* Handle error */
            throw new \Exception('ERROR - Could not find the requested product', 404);
        }

        return (object)[
            'price' => $result['price'],
            'unit' => $result['unit'] ?? "ea",
            'total' => $result['total'],
        ];
    }

    /**
     * Find a matching product for a cart item, from our saved list of products
     * @param   int $itemId
     * @return  Product|null
     */
    private function _getMatchingProductForCartItem(int $itemId): ?Product {
        $products = $this->products;

        // find product with matching id to cart item
        $product = array_find($products, fn($prod) => ($prod['id'] == $itemId));

        return $product;
    }


    /**
     * @param int|Entry $product  Product element or Craft ID for Product
     */
    private function _userCanAddProduct(int|Entry $product) {

        if (gettype($product) == 'integer') {
            // Find Product by CRAFT ID
            $product = Product::find()
                ->id($product)
                ->cache()
                ->one();
        }

        if (!$product) return false;

        if (Product::isNotStocked($product)) {
            $this->addProductError($product->id, Cart::ERROR_CODE_NONSTOCK, 'Product is no longer available');
            return false;
        }

        // check buy line access
        if (!BuyLineHelper::accountCanAccess($this->user->customerAccount->one(), $product)) {
            $this->addProductError($product->id, Cart::ERROR_CODE_RESTRICTED, 'You do not have access to this product');
            return false;
        }

        // find product certification tags
        $restrictions = $product->permissionTags->all();

        // find user permission tags
        $permissions = (object)[];
        foreach(($this->user->customerAccount->one()?->permissionTags->ids() ?? []) as $id) {
            $permissions->{$id} = true;
        }

        // check if permission exists
        foreach($restrictions as $tag) {
            if (!isset($permissions->{$tag['id']})) {
                // not allowed - set error and return false
                $this->addProductError($product->id, Cart::ERROR_CODE_RESTRICTED, $tag->restrictedMessage ?? $tag['defaultRestrictedMessage']);
                return false;
            }
        }

        // user has all required permissions
        return true;
    }

    /**
     * @param   object  $cartItem
     * @return  bool
     */
    private function _validateRow(object $cartItem, ?Product $product): bool {

        // TO DO - validate row immediately when adding to cart

        // no price
        if (!isset($cartItem->price) || is_string( $cartItem->price )) {
            $this->addProductError($cartItem->id, self::ERROR_CODE_PRODUCT_REMOVED, ($cartItem->title ?? $cartItem->id) . ": Invalid data error.");
            return false;
        }

        // find product
        if (!$product) $product = $this->_getMatchingProductForCartItem($cartItem->id);

        // no product could be found
        if (!$product) {
            $this->addProductError($cartItem->id, self::ERROR_CODE_PRODUCT_REMOVED, ($cartItem->title ?? $cartItem->id) . ": Product could not be found.");
            return false;
        }


        // ----- check nonstock ----- //
        $productStockAndPricing = $this->getProductData();
        $stock = $productStockAndPricing->{$product->productId}?->stock;

        if ($product->isNonStock && !$stock) {
            $this->addProductError($cartItem->id, self::ERROR_CODE_PRODUCT_REMOVED, ($cartItem->title ?? $product->displayTitle) . ": Product is no longer available.");
            return false;
        }

        // ----- check permissions ----- //
        // buy line access
        if (!BuyLineHelper::accountCanAccess($this->user->customerAccount->one(), $product)) {
            $this->addProductError($product->id, Cart::ERROR_CODE_PRODUCT_REMOVED, ($cartItem->title ?? $product->displayTitle) . ": You do not have access to this product");
            return false;
        }

        // TODO - permission tags

        return true;
    }
 }