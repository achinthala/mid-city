<?php

namespace modules\midcitycommerce\services;

use Craft;
use craft\db\Query;
use craft\elements\User;
use craft\helpers\ArrayHelper;
use craft\helpers\DateTimeHelper;
use craft\web\Request;
use DateTime;
use InvalidArgumentException;
use modules\customeraccounts\elements\CustomerAccount;
use modules\eclipse\services\EclipseService;
use modules\midcitycommerce\CommerceModule;
use modules\midcitycommerce\db\Table;
use modules\midcitycommerce\elements\db\OrderGenerationQuery;
use modules\midcitycommerce\elements\Order;
use modules\midcitycommerce\helpers\UserHelper;
use modules\midcitycommerce\models\OrderGeneration;
use modules\midcitycommerce\records\LineItem as LineItemRecord;
use modules\midcitycommerce\records\OrderGeneration as OrderGenerationRecord;
use Throwable;
use yii\base\Component;
use yii\base\Exception;


/**
 *  @property   EclipseService  $eclipseService     Eclipse Service
 */
class OrderGenerationService extends Component
{

    /**
     * @var array
     */
    private $_generationsByOrderId = [];


    /**
     * @var EclipseService eclipseService
     */
    private $_eclipseService;


    /**
     * @param Request $request  Craft Request class
     * @param User    $user     [optional] - the user to filter by (current user if null)
     * @return OrderGenerationQuery return a query that can be executed, or paginated
     */
    public function filterResults(Request $request, User $user = null): OrderGenerationQuery
    {
        if (!$user) $user = UserHelper::authUser();
        
        /** @var ?CustomerAccount $account */
        $account = $user->customerAccount->one();


        $generationQuery = OrderGeneration::find()
            ->withLineItems()
            ->billTo($account?->effectiveBillTo);


        // separate eclipseOid from generationId

        $idParts = $this->_splitOrderAndGenerationId($request->getQueryParam('id'));

        $eclipseOid = $idParts['eclipseOid'];
        $generationId = $idParts['generationId'];

        $total = $request->getQueryParam('total');
        $status = $request->getQueryParam('status');
        $poNumber = $request->getQueryParam('poNumber');
        $productId = $request->getQueryParam('productId');
        $createdBefore = $request->getQueryParam('createdBefore');
        $createdAfter = $request->getQueryParam('createdAfter');
        $sort = $request->getQueryParam('sort');

        // $searchQueries = [];

        // process filters
        if ($eclipseOid) {
            $generationQuery->eclipseOidSearch($eclipseOid);
        }
        if ($poNumber) {
            $generationQuery->poNumber($poNumber);
        }
        if ($productId) {
            $generationQuery->productId($productId);
        }
        if ($generationId) {
            $generationQuery->refId($generationId);
        }
        if ($status) {

            if (is_string($status) && str_contains($status, ',')) {
                $status = explode(',', $status);
            }

            $generationQuery->status($status);
        }
        // if ($search) {
        //     // $generationQuery->search($search);
        //     $searchQueries[] = $search;
        // }
        // if ($productId) {
        //     // search for product
        // }

        $generationQuery->created([
            'before' => $createdBefore,
            'after' => $createdAfter,
        ]);

        if ($sort) {
            $generationQuery->orderBy($sort);
        }

        // if (count($searchQueries)) {
        //     $generationQuery->search( join(" OR ", $searchQueries) );
        // }

        return $generationQuery;
    }


    /**
     * @param   string  $eclipseOid the eclipse order id for the order to search by
     * @return  array
     */
    public function getAllGenerationsByOrderId(string $eclipseOid): array
    {

        if (!isset($this->_generationsByOrderId[$eclipseOid])) {
            $results = OrderGeneration::find()
                ->eclipseOid($eclipseOid)
                ->withAll()
                ->orderBy('generationId ASC')
                ->all();

            $this->_generationsByOrderId[$eclipseOid] = [];

            foreach ($results as $result) {
                $orderGeneration = new OrderGeneration($result);
                $this->_generationsByOrderId[$eclipseOid][] = $orderGeneration;
            }
        }

        return $this->_generationsByOrderId[$eclipseOid];
    }

    /**
     * @param User $user    will default to current user if null
     * @return ?object
     */
    public function getLastOrderGeneration($user = null): ?object
    {
        if (!$user) $user = UserHelper::authUser();

        /** @var ?CustomerAccount $account */
        $account = $user->customerAccount->one();
        if (!$account) return null;

        $generation = OrderGeneration::find()
            ->billTo($account?->effectiveBillTo)
            ->orderBy('orderDate DESC')
            ->withLineItems()
            ->withLineItemProductResource()
            ->one();

        if (!$generation) return null;

        return $this->orderGenerationDetailsResource($generation);
    }


    /**
     * @param   int  $itemId    Craft ID of the item being viewed
     * @param   User $user      (optional) - will default to current user if null
     * @return  array
     */
    public function getLastOrdered(int $itemId, $user = null): ?array
    {
        if (!$user) $user = UserHelper::authUser();

        /** @var ?CustomerAccount $customerAccount */
        $customerAccount = $user->customerAccount->one();
        $accountId = $customerAccount?->effectiveBillTo;

        // create line item query, leftjoin order userId, sort by date, get first

        $line = (new Query())
            ->select('lines.eclipseOid, lines.dateCreated, g.id')
            ->from(Table::LINEITEMS . ' as lines')
            ->leftJoin(Table::ORDER_GENERATIONS . ' as g', [
                'and',
                'g.eclipseOid = lines.eclipseOid',
                'g.generationId = lines.generationId'
            ])
            ->where('billToId = :account', [':account' => $accountId])
            ->andWhere('itemId = :item', [':item' => $itemId])
            ->andWhere('status != "Bid"')
            ->andWhere('status != "Cancel"')
            ->orderby('lines.dateCreated desc')
            ->one();

        if (!$line) return null;
        // add this to existing order query? Or create line item query?

        // get time and format
        $date = $line['dateCreated'];

        return [
            'date' => date('F d, Y', strtotime($date)),
            'order_id' => $line['id'],
        ];
    }




    /**
     * Save an order generation.
     *
     * @param OrderGeneration $orderGeneration The Order Generation item to save.
     * @param OrderGenerationRecord $previousRecord The previous order generation record to save over (optional)
     * @param bool $runValidation Whether the Order Generation should be validated.
     * @return bool
     * @throws Throwable
     */
    public function saveOrderGeneration(OrderGeneration $orderGeneration, ?OrderGenerationRecord $previousRecord = null, bool $runValidation = true): bool
    {
        $isNewOrderGeneration = !$previousRecord && !$orderGeneration->id;

        if ($isNewOrderGeneration) {
            $orderGenerationRecord = new OrderGenerationRecord();
        } else if ($previousRecord) {
            $orderGenerationRecord = $previousRecord;
        } else {

            $orderGenerationRecord = OrderGenerationRecord::findOne($orderGeneration->id);

            if (!$orderGenerationRecord) {
                throw new Exception(Craft::t(
                    'commerce',
                    'No order generation exists with the ID “{id}”',
                    ['id' => $orderGeneration->id]
                ));
            }
        }

        if ($runValidation && !$orderGeneration->validate()) {
            error_log('Order Generation not saved due to validation error.');
            Craft::info('Order Generation not saved due to validation error.', __METHOD__);
            return false;
        }


        // Set Order Generation Fields

        foreach (OrderGenerationRecord::SETTABLE_FIELDS as $field) {
            $orderGenerationRecord->{$field} = $orderGeneration->{$field};
        }


        if (!$orderGeneration->hasErrors()) {
            $db = Craft::$app->getDb();
            $transaction = $db->beginTransaction();

            try {
                $success = $orderGenerationRecord->save(false);

                if ($success) {
                    $dateCreated = DateTimeHelper::toDateTime($orderGenerationRecord->dateCreated);
                    $dateUpdated = DateTimeHelper::toDateTime($orderGenerationRecord->dateUpdated);
                    $orderGeneration->dateCreated = $dateCreated;
                    $orderGeneration->dateUpdated = $dateUpdated;

                    if ($isNewOrderGeneration) {
                        $orderGeneration->id = $orderGenerationRecord->id;
                    }

                    $transaction->commit();
                }
            } catch (Throwable $e) {
                $transaction->rollBack();
                throw $e;
            }

            // if ($success && $this->hasEventHandlers(self::EVENT_AFTER_SAVE_GENERATION)) {
            //     $this->trigger(self::EVENT_AFTER_SAVE_GENERATION, new OrderGenerationEvent([
            //         'orderGeneration' => $orderGeneration,
            //         'isNew' => $isNewOrderGeneration,
            //     ]));
            // }

            // Clear cache on save
            if (isset($this->_generationsByOrderId[$orderGeneration->eclipseOid])) {
                unset($this->_generationsByOrderId[$orderGeneration->eclipseOid]);
            }

            return $success;
        }

        return false;
    }

    /**
     * Get an order generation by its ID.
     *
     * @param int $id the order generation ID
     * @return OrderGeneration|null order generation or null, if not found.
     */
    public function getOrderGenerationById(int $id): ?OrderGeneration
    {
        $result = OrderGeneration::find()
            ->id($id)
            ->withAll()
            ->one();

        return $result;
    }

    /**
     * Create an order generation.
     *
     * @param string $eclipseOid    The eclipse order ID the order generation is associated with
     * @param int $generationId     The generation ID (1, 2, 3...) assigned by eclipse
     * 
     * @param Order|null $order Optional, lets the order generation created have the right order object assigned to it in memory. You will still need to supply the $orderId param.
     * @return OrderGeneration
     * @throws \Exception
     */
    public function createOrderGeneration(
        ?string $eclipseOid,
        array $data,
        ?Order $order = null
    ): OrderGeneration {
        if (!$eclipseOid && !$order) {
            throw new InvalidArgumentException('Either an order or order ID are required');
        }

        // if ship date is more than the year 2240, set it to null
        if (isset($data['shipDate']) && strtotime($data['shipDate']) > strtotime('2240-01-01')) {
            $data['shipDate'] = null;
        }

        $data['totalTax'] = $data['taxTotal']?->value;
        $data['subtotal'] = $data['priceTotal']?->value; //TODO get this from lines * qty - not always correct from eclipse
        $data['invoiceDate'] = $data['glDate'] ?? null;

        $data['discount'] = $data['cashDiscountAmount']?->value ?? null;
        $data['discountDate'] = $data['cashDiscountDate'] ?? null;
        $data['paymentDate'] = $data['paymentDate'] ?? null;
        $data['balanceDue'] = $data['balanceDue']?->value ?? null;


        $generation = new OrderGeneration($data);
        $generation->eclipseOid = $eclipseOid;


        if (!$order) {
            $order = Order::find()
                ->eclipseOid($eclipseOid)
                ->one();
        }
        $generation->setOrder($order);

        return $generation;
    }

    /**
     * Deletes all order generations associated with an order, per the order's eclipseOid.
     *
     * @param string $eclipseOid the order's eclipse ID
     * @return bool whether any order generations were deleted
     */
    public function deleteAllgenerationsByOrderId(string $eclipseOid): bool
    {
        return (bool)OrderGenerationRecord::deleteAll(['eclipseOid' => $eclipseOid]);
    }


    /**
     * @param array|Order[] $orders
     * @param bool          $applyLineItemsFromOrders  set to true if orders are already populated with line items
     * @return Order[]
     */
    public function eagerLoadGenerationsForOrders(array &$orders)
    {
        $orderIds = ArrayHelper::getColumn($orders, 'eclipseOid');
        $generationResults = OrderGeneration::find()->eclipseOid($orderIds)->all();

        $generations = [];

        foreach ($generationResults as $generation) {
            $generations[$generation->eclipseOid] = $generations[$generation->eclipseOid] ?? [];
            $generations[$generation->eclipseOid][] = $generation;
        }

        foreach ($orders as $key => $order) {

            if (isset($generations[$order->eclipseOid])) {
                $order->setGenerations($generations[$order->eclipseOid]);
                $orders[$key] = $order;
            }
        }

        return $orders;
    }


    /**
     * @param   Order|string            $order              Order object or eclipseOid
     * @param   OrderGeneration[]|int[] $generationsToKeep  array of OrderGeneration objects, or generationIds
     */
    public function deleteOrphanedGenerations(Order|string $order, array $generationsToKeep)
    {
        $orderId = $order instanceof Order ? $order->eclipseOid : $order;

        if (!count($generationsToKeep)) {
            error_log("skipping delete orphaned generations for order #$orderId");
            CommerceModule::log("skipping delete orphaned generations for order #$orderId - at least one generation to keep is required");
            return;
        }

        // get Generation IDs from OrderGenerations or generation ID strings
        $generationIds = array_map(function ($gen) {
            if ($gen instanceof OrderGeneration) return $gen->generationId;
            return $gen;
        }, $generationsToKeep);

        $generationsToDelete = OrderGenerationRecord::find()
            ->where(['eclipseOid' => $orderId])
            ->andWhere("generationId NOT IN (" . join(',', $generationIds) . ")")
            ->all();

        foreach ($generationsToDelete as $gen) {
            $gen->delete();
        }

        if (count($generationsToDelete)) {
            // remove line items too
            $lineItemsToDelete = LineItemRecord::find()
                ->where(['eclipseOid' => $orderId])
                ->andWhere("generationId NOT IN (" . join(',', $generationIds) . ")")
                ->all();


            foreach ($lineItemsToDelete as $lineItem) {
                $lineItem->delete();
            }
        }
    }


    /**
     * @param OrderGeneration[] $generations  An array of order generations
     * @return object[]         Returns an array of standard formatted objects with basic order generation information,
     *                          to be returned as JSON
     */
    public function orderGenerationResource(array $generations): array
    {

        return array_map(function ($generation) {
            $orderDate = $generation->orderDate?->format("M d, Y");
            $shipDate = $generation->shipDate?->format("M d, Y");

            return (object)[
                'id' => $generation->id,
                'eclipseOid' => $generation->eclipseOid,
                'generationId' => $generation->generationId,
                'refNumber' => $generation->refNumber,
                'poNumber' => $generation->poNumber,
                'orderDate' => $orderDate,
                'shipDate' => $shipDate,
                'total' => $generation->total,
                'status' => $generation->orderStatusSearchName,
                'productIds' => array_map(function ($line) {
                    return $line->productId;
                }, $generation->lineItems),
                'invoiceURL' => $generation->invoiceURL,
            ];
        }, $generations);
    }

    /**
     * @param ?OrderGeneration    $orders  A single order generation
     * @return object   Returns a standard formatted object with order information,
     *                  to be returned as JSON
     */
    public function orderGenerationDetailsResource(?OrderGeneration $generation): object
    {
        if (!$generation) return (object)[];

        $orderDate = $generation->orderDate->format("M d, Y");
        $invoiceDate = $generation->invoiceDate?->format("M d, Y");
        $shipDate = $generation->shipDate?->format("M d, Y");

        $resource = (object)[
            'id' => $generation->id,
            'eclipseOid' => $generation->eclipseOid,
            'generationId' => $generation->generationId,
            'refNumber' => $generation->refNumber,
            'orderType' => $generation->orderType,
            'orderDate' => $orderDate,
            'invoiceDate' => $invoiceDate,
            'shipDate' => $shipDate,
            'poNumber' => $generation->poNumber,
            'status' => $generation->orderStatusName,
            'total' => $generation->total,
            'shipping_instructions' => $generation->shippingInstructions,
            'shipping_address' => $generation->shippingAddress,
            'line_items' => $generation->lineItems,
            'invoiceURL' => $generation->invoiceURL,
        ];

        return $resource;
    }


    public function getEclipseService(): EclipseService
    {
        if (!$this->_eclipseService) {
            $this->_eclipseService = new EclipseService();
        }

        return $this->_eclipseService;
    }


    // ========== PRIVATE FUNCTIONS =========== //

    /**
     * Take a string (ex. S4427922.001) and split into eclipse order Id and generation Id
     * @param   string  $orderId
     * @return  array   keys: eclipseOid, generationId
     */
    private function _splitOrderAndGenerationId(?string $orderId): array
    {
        if (!$orderId) $orderId = '.';
        $orderId = str_replace('-', '.', $orderId);

        $parts = explode('.', $orderId);
        return [
            'eclipseOid' => $parts[0] ?? null,
            'generationId' => $parts[1] ?? null,
        ];
    }
}
