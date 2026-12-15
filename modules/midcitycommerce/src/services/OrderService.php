<?php

namespace modules\midcitycommerce\services;

use Carbon\Carbon;
use Craft;
use craft\db\Query;
use craft\elements\User;
use craft\helpers\ArrayHelper;
use craft\web\Request;
use DateTime;
use modules\customapi\elements\Product;
use modules\customeraccounts\elements\CustomerAccount;
use modules\customeraccounts\services\AccountsService;
use modules\eclipse\services\OrdersService as EclipseOrdersService;
use modules\midcitycommerce\db\Table;
use modules\midcitycommerce\elements\db\OrderQuery;
use modules\midcitycommerce\elements\db\OrderStatusQuery;
use modules\midcitycommerce\elements\Order;
use modules\midcitycommerce\elements\OrderStatus;
use modules\midcitycommerce\helpers\UserHelper;
use modules\midcitycommerce\models\Cart;
use modules\midcitycommerce\records\LineItem;
use yii\base\Component;


/**
 *  @property-read  array   statusOptions   get the order status options for the given user
 *  @property-read  array   shippingMethods get the shipping method options for the given user
 *  @property       ShipViaService  $shipViaService     Ship Via Service
 *  @property       LineItemService $lineItemService    Line Item Service
 *  @property       OrderGenerationService $orderGenerationService  Order Generation Service
 *  @property       MailService     $mailService        Mail Service
 */
class OrderService extends Component
{

    const SALES_SOURCE = "WOE";

    // products ordered with - cache duration in seconds
    const ORDERED_WITH_CACHE_DURATION = 60 * 60 * 24 * 30; //one month


    /**
     * @var ShipViaService shipViaService
     */
    private $_shipViaService;

    /**
     * @var LineItemService lineItemService
     */
    private $_lineItemService;

    /**
     * @var OrderGenerationService orderGenerationService
     */
    private $_orderGenerationService;

    /**
     * @var MailService mailService
     */
    private $_mailService;



    /**
     * @param Request $request  Craft Request class
     * @param User    $user     [optional] - the user to filter by (current user if null)
     * @return object           Pagination object - orders accessible under key "items".
     */
    public function filter(Request $request, User $user = null): object
    {
        if (!$user) $user = UserHelper::authUser();

        $orderQuery = Order::find()
            ->user($user);

        $id = $request->getQueryParam('id');
        $total = $request->getQueryParam('total');
        $search = $request->getQueryParam('search');
        $productId = $request->getQueryParam('productId');
        $createdBefore = $request->getQueryParam('createdBefore');
        $createdAfter = $request->getQueryParam('createdAfter');
        $sort = $request->getQueryParam('sort');

        $searchQueries = [];

        // process filters
        if ($id) {
            $orderQuery->eclipseOid($id);
        }
        // if ($total) {
        //     $orderQuery->total($total);
        // }
        if ($search) {
            // $orderQuery->search($search);
            $searchQueries[] = $search;
        }
        if ($productId) {
            // search for product
        }

        $orderQuery->created([
            'before' => $createdBefore,
            'after' => $createdAfter,
        ]);

        if ($sort) {
            $orderQuery->orderBy($sort);
        }

        if (count($searchQueries)) {
            $orderQuery->search(join(" OR ", $searchQueries));
        }

        $res = $orderQuery->paginate($request->getQueryParam('page'));
        $res->items = $this->orderResource($res->items);

        return $res;
    }

    /**
     * @param int   $id order ID
     * @return object   order details resource
     */
    public function getOrderById(int $id)
    {
        $order = Order::find()
            ->id($id)
            ->withAll()
            ->one();


        if (!$order) throw new \Exception("Order not found");

        if ($order->userId != UserHelper::authUser()?->id) throw new \Exception("You do not have access to this order", 404);

        return $this->orderDetailsResource($order);
    }

    /**
     * @param array|Order[] $orders
     * @return Order[]
     */
    public function eagerLoadUsersForOrders(array &$orders): array
    {

        $userIds = ArrayHelper::getColumn($orders, 'userId');
        $userResults = User::find()
            ->id($userIds)
            ->orderBy('id')
            ->all();

        $usersById = (object)[];
        foreach ($userResults as $user) {
            $usersById->{$user->id} = $user;
        }

        foreach ($orders as $order) {
            $user = $order->userId ? $usersById->{$order->userId} : null;
            $order->setUser($user);
        }

        return $orders;
    }


    /**
     * @param array|Order[] $orders
     * @return Order[]
     */
    public function eagerLoadCustomerAccountsForOrders(array &$orders): array
    {
        $eclipseIds = ArrayHelper::getColumn($orders, 'billToId');
        $accountResults = CustomerAccount::find()
            ->eclipseId($eclipseIds)
            ->orderBy('id')
            ->all();

        $accountsById = (object)[];
        foreach ($accountResults as $account) {
            $accountsById->{$account->eclipse_id} = $account;
        }

        foreach ($orders as $order) {
            $account = $order->billToId ? $accountsById->{$order->billToId} : null;
            $order->setCustomerAccount($account);
        }

        return $orders;
    }



    /**
     * @param User $user    will default to current user if null
     * @return ?object
     */
    public function getLastOrder($user = null): ?object
    {
        if (!$user) $user = UserHelper::authUser();

        $order = Order::find()
            ->user($user)
            ->orderBy('dateCreated DESC')
            ->withLineItems()
            ->withLineItemProductResource()
            ->one();

        if (!$order) return null;

        return $this->orderDetailsResource($order);
    }


    /**
     * Get order status options for the current user
     * @return array
     */
    public function getStatusOptions(): array
    {
        $user = UserHelper::authUser();
        $acct = $user->customerAccount->one();

        if (!$acct) return [];

        $statuses = array_values($acct->orderStatusOptions->all());

        $default = array_reduce($statuses, function ($default, $status) {
            if (!$default) return $status;
            if ($status->letter < $default->letter) return $status;
            return $default;
        }, null);

        return array_map(function ($status) use ($default) {
            return [
                'value' => $status->handle,
                'label' => $status->title,
                'default' => $status->id == $default?->id
            ];
        }, $statuses);
    }

    /**
     * Find items most commonly ordered with a given item
     * @param   int $itemId
     * @param   int $limit (optional) - default is 3
     * @return  Product[]
     */
    public function productsOrderedWith(int $itemId, int $limit = 3): array {

        // TODO change itemId to productId?
        
        // first, check the cache
        $results = $this->_getOrderedWithCache($itemId, $limit);

        if (!$results) {
            // subquery to find orders containing the queried item
            $timestamp = date('Y-m-d H:i:s', strtotime("-6 months"));
            $subquery = (new Query())
                ->select('orderId')
                ->from(Table::LINEITEMS)
                ->where(['itemId' => $itemId])
                ->andWhere(['>=', 'dateCreated', $timestamp]) //optional - only look at last X timeframe?
                ->groupBy('orderId');

            // find items in these orders and count
            $query = (new Query())
                ->select('li.itemId, COUNT(*) AS itemCount')
                ->from(Table::LINEITEMS . ' AS li')
                ->leftJoin(Table::ORDERS . ' AS o', 'li.orderId = o.id')
                ->where("li.itemId <> $itemId")
                ->andWhere(['in', 'o.id', $subquery])
                ->groupBy('li.itemId')
                ->orderBy('itemCount DESC')
                ->limit($limit);

            // TODO set default if fewer than $limit are found? How to handle items that are not enabled?
            // could try setting the limit higher, then searching for products with the supplied limit,
            //   ordering by the order of results from this query
            
            try {
                // Execute the main query
                $results = $query->column();
                $this->_setOrderedWithCache($itemId, $limit, $results);
                
            } catch (\Throwable $e) {
                // Handle any potential database errors
                error_log( "Error: " . $e->getMessage() );
                $results = [];
            }
        }

        // load products by item ids
        $products = Product::find()
            ->id($results)
            ->all();
            
        return $products;
    }

    /**
     * Get ALL order status options
     * @return OrderStatusQuery
     */
    public function statuses(): OrderStatusQuery
    {
        return OrderStatus::find();
    }

    /**
     * Get ALL order status options
     * @return OrderStatusQuery
     */
    public function orderSearchStatuses(): OrderStatusQuery
    {
        return OrderStatus::find();
    }

    /**
     * Get shipping method options for the current user
     * @return array
     */
    public function getShippingMethods(): array
    {

        $willCall = $this->shipViaService->getWillCallOption(UserHelper::authUser());

        return [
            [
                'label' => 'Delivery - FREE',
                'value' => 'delivery'
            ],
            [
                'value' => $willCall['label'],
            ],
            [
                'value' => 'Leave On Dock'
            ],
            // [
            //     'value' => 'UPS'
            // ],
        ];
    }

    public function getShipViaService(): ShipViaService
    {
        if (!$this->_shipViaService) {
            $this->_shipViaService = new ShipViaService();
        }

        return $this->_shipViaService;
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

    public function getMailService(): MailService
    {
        if (!$this->_mailService) {
            $this->_mailService = new MailService();
        }

        return $this->_mailService;
    }

    /**
     * @param   object    $query
     * @return  Order
     */
    public function createNewOrder(object $query): Order
    {


        $user = UserHelper::authUser();
        if (!$user) {
            Craft::$app->getResponse()->setStatusCode(403);
            return $this->asJson([
                'message' => 'Could not find authorized user'
            ]);
        }

        if (!$user->can('mcc:edit-shipping-info')) {
            // get list of allowed addresses

            $accServ = new AccountsService();
            $addresses = $accServ->myShippingAddresses;

            // find allowed address by street name
            $matchedAddresses = array_values(array_filter($addresses, function($addr) use ($query) {
                return $addr->shipToId == $query->shipToId && $addr->street1 == $query->street1;
            }));

            if (count($matchedAddresses) > 1) {
                $matchedAddresses = array_values(array_filter($addresses, function($addr) use ($query) {
                    return $addr->street2 == $query->street2 && $addr->zip == $query->zip;
                }));
            }

            // use first address if not found. Will be billing address of first acceptable account.
            $address = $matchedAddresses[0] ?? $addresses[0] ?? null;

            if (!$address) {
                Craft::$app->getResponse()->setStatusCode(500);
                return $this->asJson([
                    'message' => 'No valid shipTo addresses found for this account'
                ]);
            }

            // replace shipping info with selected address
            $query->shippingName = $accServ->myCustomerAccount?->title;
            $query->street1 = $address->street1;
            $query->street2 = $address->street2;
            $query->city = $address->city;
            $query->state = $address->state;
            $query->zip = $address->zip;
            $query->country = $address->country;
            $query->shipToId = $address->shipToId;
        }

        $userCart = new Cart();

        // Create Order
        $order = new Order([
            'user' => $user,
            'lineItems' => $userCart->rows,
            'query' => $query,
        ]);

        if (!!$query->acknowledgeCompatibility) {
            $checkoutSettings = Craft::$app->getGlobals()->getSetByHandle('checkoutSettings');

            $text = $checkoutSettings->equipmentCompatibilityVerificationMessage;
            $order->internalNotes = "Customer Acknowledgement (web user $user->username): $text";
        }

        /** @var ?CustomerAccount $acct */
        $acct = $user->customerAccount->one();

        error_log('creating new order:');
        error_log('bill to customer set: ' . $order->billToCustomer);
        error_log('user: ' . $user->id);
        error_log('customer account eclipse id: ' . $acct?->eclipse_id);
        error_log('customer account billToId: ' . $acct?->billToId);

        // shipVia logic
        $order->setShipVia( $this->shipViaService->getShipViaID($query->shippingMethod, $user) );

        // submit order to eclipse
        $results = $this->submitOrderToEclipse($order);

        // ******************************************* //
        // ***************** BUGFIX ****************** //
        // ******************************************* //
        // 
        // Sometimes the eclipse order sync somehow pulls the created order before we manage to save to the database.
        // Check whether there is an existing order, and if so, use that order's id, uid, and dateCreated as a basis for saving the new order

        $foundExistingOrder = Order::find()->eclipseOid($order->eclipseOid)->one();
        if ($foundExistingOrder) {
            $order->id = $foundExistingOrder->id;
            $order->uid = $foundExistingOrder->uid;
            $order->dateCreated = $foundExistingOrder->dateCreated;
        }
        // ******************************************* //
        // ******************************************* //

        // Try to save it
        if (!Craft::$app->elements->saveElement($order)) {
            // ERROR HANDLING

            error_log('error saving order:');
            error_log(json_encode($order->getErrors()));

            $this->mailService->sendOrderConfirmation($order);

            Craft::$app->getResponse()->setStatusCode(500);

            throw new \Exception('Order successfully submitted, but could not save to database. You should see it in your order history in the next 5-10 minutes.');
        }

        // SUCCESS

        $this->mailService->sendOrderConfirmation($order);

        // clear user cart
        $userCart->empty();

        return $order;
    }


    /**
     * Submit an order object to eclipse, and get the return results. Some properties will be set on the supplied order, such as eclipseOid and Order Date.
     * @param   Order   $order
     * @param   bool    $preview    optional - default is false
     * @return  object
     */
    public function submitOrderToEclipse(Order &$order, bool $preview = false): object
    {
        // submit order via eclipse
        $eos = new EclipseOrdersService();

        // format order
        $setItemPrices = !$preview;
        $data = $this->_prepareOrder($order, $setItemPrices);

        error_log('order submission data' . ($preview ? " (preview)" : "") . ':');
        error_log(json_encode($data));

        $results = $eos->submitOrder($data, $preview);

        error_log('RESULTS from eclipse:');
        error_log(json_encode($results));

        // apply data that is only obtained from eclipse
        $order->eclipseOid = $results->eclipseOid;
        $order->orderedBy = $results->generations[0]?->orderedByName;

        $orderDate = Carbon::parse($results->generations[0]?->orderDate ?? '5:00:00');
        $order->orderDate = $orderDate;
        $order->billToId = $results->generations[0]?->billToId ?? $order->billToId;
        $order->nextGenId = $results->nextGenId;


        // set generations from eclipse results
        $generations = [];
        foreach ($results->generations as $generationData) {
            $generation = $this->orderGenerationService->createOrderGeneration(
                null,
                (array)$generationData,
                $order
            );
            $generations[] = $generation;
        }
        $order->setGenerations($generations);


        // reset line-items from eclipse results
        $order->setLineItems([]);
        $lineItems = [];
        foreach ($results->lines as $lineData) {
            $lineItem = $this->lineItemService->createLineItemFromEclipseData($lineData, $order)[0];
            $lineItem->loadProductResource(); // this is required for confirmation email
            $lineItems[] = $lineItem;
        }
        $order->setLineItems($lineItems);


        return $results;
    }


    /**
     * @param Order[]   $orders  An array of orders
     * @return object[] Returns an array of standard formatted objects with basic order information,
     *                  to be returned as JSON
     */
    public function orderResource(array $orders): array
    {

        return array_map(function ($order) {

            $dateCreated = $order->dateCreated->format("M d, Y");

            return (object)[
                'id' => $order->id,
                'eclipse_id' => $order->eclipseOid,
                'orderDate' => $dateCreated,
                'total' => $order->total,
                'status' => $order->orderStatusName,
                'productIds' => array_map(function ($line) {
                    return $line->productId;
                }, $order->lineItems),
            ];
        }, $orders);
    }

    /**
     * @param ?Order    $orders  A single order
     * @return object   Returns a standard formatted object with order information,
     *                  to be returned as JSON
     */
    public function orderDetailsResource(?Order $order): object
    {
        if (!$order) return (object)[];

        $dateCreated = $order->dateCreated->format("F d, Y");

        return (object)[
            'id' => $order->id,
            'eclipseOid' => $order->eclipseOid,
            'orderDate' => $dateCreated,
            'poNumber' => $order->customerPONumber,
            'status' => $order->orderStatusName,
            'total' => $order->total,
            'shipping_instructions' => $order->shippingInstructions,
            'shipping_address' => $order->shippingAddress,
            'line_items' => $order->lineItems,
        ];
    }


    /**
     * Prepare an order for submission to eclipse
     * @param   Order   $order
     * @return  array
     */
    private function _prepareOrder(Order $order, bool $overrideItemPrices = true): array
    {

        $user = UserHelper::authUser();

        /** @var ?CustomerAccount $customerAccount */
        $customerAccount = $user->customerAccount->one();

        // Line Items
        $lines = array_map(function ($line) use ($overrideItemPrices) {
            if ($overrideItemPrices && !$line->unitPrice) {
                error_log("no price for line item: " . json_encode($line));
            }
            return [
                "lineItemProduct" => [
                    "productId" => $line->productId,
                    "quantity" => $line->qty, //number of unit (eg. 2 bx(18) would be 2)
                    "um" => $line->unit, //unit name
                    "umQuantity" => $line->unitQty, //how many items in a unit (eg. 18)
                    "unitPrice" => ($overrideItemPrices && $line->unitPrice) ? $line->unitPrice : null, //price of an individual item. If 0 or empty, will not override price
                    "comments" => $line->note,
                    "commentsId" => 1,
                ],
            ];
        }, $order->lineItems);

        // get user branch
        $userBranch = $customerAccount?->storeSelector->one()?->warehouseId;

        // todo? get shipping branch
        // this is based on shipvia

        //--------- ORDER FIXES: ---------//
        // correct La Porte to LaPorte

        if ( $order->zip == "46350" && strtolower($order->city) == "la porte") {
            $order->city = str_replace(" ", "", $order->city); //remove space, don't override character case
        }

        $order->city = trim($order->city);
        $order->zip = trim($order->zip);

        //--------------------------------//
        error_log("customer account bill to: " . $customerAccount?->effectiveBillTo);

        // Return Data
        $data = [
            "priceBranch" => $userBranch, //user branch
            "shipBranch" => $order->shipBranch, //apply shipVia logic
            'billToCustomer' => $order->billToCustomer ?? $customerAccount?->effectiveBillTo,
            'shipToCustomer' => $order->shipToCustomer ?? $customerAccount?->defaultShipToId,
            'orderStatus' => $order->orderStatus,
            'salesSource' => self::SALES_SOURCE,
            'writer' => self::SALES_SOURCE,

            "requiredDate" => $order->requiredDate?->format(DateTime::ATOM), //check
            "shipVia" => $order->shipVia ?? 'OUR TRUCK 1', //save this as a string
            "customerPONumber" => $order->customerPONumber,
            "telephone" => $order->phone,
            "email" => $order->email,
            "street1" => $order->street1,
            "street2" => $order->street2,
            "city" => $order->city,
            "state" => $order->state,
            "postalCode" => $order->zip,
            "orderBy" => $user->fullName,
            // "orderByContactId" => $user->contactId,
            // "country" => $order->country,
            "shippingInstructions" => $order->shippingInstructions ?? " ",
            "internalNotes" => $order->internalNotes ?? "",
            // "taxExemptCode" => "string",
            // "taxExemptId" => "string",
            // "taxJurisdiction" => "string",
            // "taxOverrideAmt" => 0,
            // "quoteStatus" => "string",
            // "shipFromVendor" => "string",
            // "consigmentType" => "NonConsignmentOrder", // ///
            "lines" => $lines,
        ];

        error_log('bill to customer: ' . $data['billToCustomer']);

        return $data;
    }

    /**
     * Get the current customer ID
     * @return ?int
     */
    private function _customerId(): ?int
    {
        $user = UserHelper::authUser();
        return $user->customerAccount->one()->eclipse_id;
    }


    // PRODUCTS ORDERED WITH CACHE

    /**
     * @param   int $itemId
     * @param   int $limit
     * @return  array
     */
    private function _getOrderedWithCache(int $itemId, int $limit): ?array {

        $results = Craft::$app->cache->get($this->_getOrderedWithKey($itemId, $limit));
        if (!$results) return null;
        return $results;
    }

    /**
     * @param   int $itemId
     * @param   int $limit
     * @param   array   $results
     * @return  bool
     */
    private function _setOrderedWithCache(int $itemId, int $limit, array $results): bool {
        Craft::$app->cache->set($this->_getOrderedWithKey($itemId, $limit), $results, self::ORDERED_WITH_CACHE_DURATION );
        return !!count($results);
    }

    private function _getOrderedWithKey(int $itemId, int $limit): string {
        return "ordered_with_product_$itemId" . "_limit_$limit";
    }

}
