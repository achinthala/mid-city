<?php

namespace modules\midcitycommerce\elements;

use Carbon\Carbon;
use Craft;
use craft\base\Element;
use craft\models\FieldLayout;
use craft\elements\db\ElementQueryInterface;
use craft\elements\Entry;
use craft\elements\User;
use craft\events\RegisterElementActionsEvent;
use craft\helpers\DateTimeHelper;
use craft\helpers\Html;
use craft\helpers\UrlHelper;
use DateTime;
use modules\customeraccounts\elements\CustomerAccount;
use modules\midcitycommerce\CommerceModule;
use modules\midcitycommerce\db\Table;
use modules\midcitycommerce\elements\actions\DeleteOrder;
use modules\midcitycommerce\elements\db\OrderQuery;
use modules\midcitycommerce\elements\LineItem;
use modules\midcitycommerce\models\OrderGeneration;
use modules\midcitycommerce\records\LineItem as LineItemRecord;
use modules\midcitycommerce\records\OrderGeneration as OrderGenerationRecord;
use modules\midcitycommerce\services\LineItemService;
use modules\midcitycommerce\services\ShipViaService;
use modules\midcitycommerce\services\TaxRateService;
use yii\base\Event;
use yii\base\InvalidCallException;



/**
 * Order model
 *
 * @property        User $user
 * @property        LineItem[] $lineItems
 * @property        OrderGeneration[] $generations
 * @property-read   object  $shippingAddress
 * @property-read   object  $billingAddress
 * @property-read   float   $subtotal
 * @property-read   float   $totalTax
 * @property-read   float   $totalShipping
 * @property-read   string  $orderStatusName
 * @property-read   Entry   $shipBranchLocation
 */

class Order extends Element
{

    /***** OTHER CONSTS *****/
    // Tax rates moved to TaxRateService
    const SHIPPING_COST = 0;
    /************************/


    /**
     * @var int User Id
     */
    public $userId;

    /**
     * @var string Ordered By Name
     */
    public $orderedBy;


    /**
     * @var int billToId
     */
    public $billToId;


    /**
     * @var int nextGenId
     */
    public $nextGenId;


    /**
     * @var string User Id
     */
    public $eclipseOid;

    /**
     * @var string Customer PO Number
     */
    public $customerPONumber;

    /**
     * @var int price branch
     */
    public $priceBranch;

    /**
     * @var int ship branch
     */
    public $shipBranch;

    /**
     * @var int Bill To Customer
     */
    public $billToCustomer;

    /**
     * @var int Ship To Customer
     */
    public $shipToCustomer;

    /**
     * @var string orderStatus
     */
    public $orderStatus;

    /**
     * @var DateTime ship date
     */
    public $shipDate;

    /**
     * @var DateTime required date
     */
    public $requiredDate;

    /**
     * @var DateTime order date
     */
    public $orderDate;

    /**
     * @var string shippingMethod
     */
    public $shippingMethod;

    /**
     * @var string shipVia
     */
    public $shipVia;

    /**
     * @var string phone
     */
    public $phone;


    /**
     * @var string email
     */
    public $email;


    /**
     * @var string street1
     */
    public $street1;

    /**
     * @var string street2
     */
    public $street2;


    /**
     * @var string city
     */
    public $city;


    /**
     * @var string state
     */
    public $state;

    /**
     * @var string zip
     */
    public $zip;


    /**
     * @var string country
     */
    public $country;


    // variables beginning with billing_ designate company address

    /**
     * @var string billing_street1
     */
    public $billing_street1;

    /**
     * @var string billing_street2
     */
    public $billing_street2;


    /**
     * @var string billing_city
     */
    public $billing_city;


    /**
     * @var string billing_state
     */
    public $billing_state;

    /**
     * @var string billing_zip
     */
    public $billing_zip;


    /**
     * @var string billing_country
     */
    public $billing_country;


    /**
     * @var string comments
     */
    public $comments;

    /**
     * @var ?string internalNotes
     */
    public $internalNotes;

    /**
     * @var string shippingInstructions - used only for submitting orders, then will move to generations
     */
    public $shippingInstructions;

    /**
     * @var string shippingName - used only for submitting orders, then will move to generations as "shipToName"
     */
    public $shippingName;

    /**
     * @var float Total
     */
    public $total;


    /**
     * @var bool lineItemsDidLoad
     */
    public $lineItemsDidLoad = false;


    // /**
    //  * This is the unique number (hash) generated for the order when it was first created.
    //  *
    //  * @var string Number
    //  * ---
    //  * ```php
    //  * echo $order->number;
    //  * ```
    //  * ```twig
    //  * {{ order.number }}
    //  * ```
    //  */
    // public $number;

    // /**
    //  * This is the the reference number generated once the order was completed.
    //  * While the order is a cart, this is null.
    //  *
    //  * @var string Reference
    //  * ---
    //  * ```php
    //  * echo $order->reference;
    //  * ```
    //  * ```twig
    //  * {{ order.reference }}
    //  * ```
    //  */
    // public $reference;

    /**
     * @var User
     * @see Order::getUser()
     * @see Order::setUser()
     * ---
     * ```php
     * echo $order->user;
     * ```
     * ```twig
     * {{ order.user }}
     * ```
     */
    private $_user;


    /**
     * @var CustomerAccount
     * @see Order::getCustomerAccount()
     * @see Order::setCustomerAccount()
     * ---
     * ```php
     * echo $order->customerAccount;
     * ```
     * ```twig
     * {{ order.customerAccount }}
     * ```
     */
    private $_customerAccount;


    /**
     * @var LineItem[]
     * @see Order::setLineItems() To set the order line items
     * @see Order::getLineItems() To get the order line items
     * ---
     * ```php
     * foreach ($order->getLineItems() as $lineItem) {
     * echo $lineItem->description';
     * }
     * ```
     * ```twig
     * {% for lineItem in order.lineItems %}
     * {{ lineItem.description }}
     * {% endfor %}
     * ```
     */
    private $_lineItems;


    /**
     * @var OrderGeneration[]
     * @see Order::setGenerations() To set the order generations
     * @see Order::getGenerations() To get the order generations
     * ---
     * ```php
     * foreach ($order->generations as $generation) {
     * echo $generation->generationId';
     * }
     * ```
     * ```twig
     * {% for generation in order.generations %}
     * {{ generation.generationId }}
     * {% endfor %}
     * ```
     */
    private $_generations;

    /**
     * @var Entry
     */
    private $_shipBranchLocation;

    /**
     * @var bool
     */
    private $_deleteMissingGenerationsOnSave;




    /**
     * @inheritdoc
     */
    public function init(): void
    {
        // Set default properties on the order

        parent::init();
    }



    /**
     * @inheritdoc
     */
    public function __construct($config = [])
    {
        $this->_deleteMissingGenerationsOnSave = false;

        if (isset($config['query'])) {
            $query = $config['query'];
            unset($config['query']);

            if (isset($query->shipDate)) {
                $query->shipDate = Carbon::parse($query->shipDate);
            }
            if (isset($query->requiredDate)) {
                $query->requiredDate = Carbon::parse($query->requiredDate);
            }

            $query->shippingInstructions = nl2br(strip_tags($query->shippingInstructions ?? ''));

            $config = array_merge($config, [
                'shippingInstructions' => $query->shippingInstructions ?? null,
                'customerPONumber' => $query->customerPONumber ?? null,
                'orderStatus' => $query->orderStatus ?? null,
                'shipDate' => $query->shipDate ?? null,
                'requiredDate' => $query->requiredDate ?? null,
                'shippingMethod' => $query->shippingMethod ?? null,
                'shipVia' => $query->shipVia ?? null,
                'phone' => $query->phone ?? null,
                'email' => $query->email ?? null,
                'shippingName' => $query->shippingName ?? null,
                'street1' => $query->street1 ?? null,
                'street2' => $query->street2 ?? null,
                'city' => $query->city ?? null,
                'state' => $query->state ?? null,
                'zip' => $query->zip ?? null,
                'country' => $query->country ?? null,
                'shipToCustomer' => $query->shipToId ?? null,
            ]);
        }

        if (isset($config['user']) && $config['user'] instanceof User) {
            $user = $config['user'];
            /** @var ?CustomerAccount $acct */
            $acct = $user->customerAccount->one();
            $branch = $acct?->storeSelector->one()?->warehouseId;

            if ($acct) {
                $config = array_merge($config, [
                    'priceBranch' => $branch,
                    'shipBranch' => $branch,
                    'billToId' => $acct->effectiveBillTo, //used for saving order
                    'billToCustomer' => $acct->effectiveBillTo, //used for submitting to eclipse
                    'shipToCustomer' => $config['shipToCustomer'] ?? $acct->defaultShipToId, //used for submitting to eclipse
                    'billing_street1' => $acct->billingAddress->street1,
                    'billing_street2' => $acct->billingAddress->street2,
                    'billing_city' => $acct->billingAddress->city,
                    'billing_state' => $acct->billingAddress->state,
                    'billing_zip' => $acct->billingAddress->zip,
                    'billing_country' => $acct->billingAddress->country,
                ]);
            }

            // depending on customer permissions, also populate shipping address fields from default user props
        }

        // get the line items and store afterward
        $lineItems = $config['lineItems'] ?? [];
        $config['lineItems'] = [];


        parent::__construct($config);

        // title will be used in the cp index view
        $this->title = $this->eclipseOid;

        // set line items
        if (count($lineItems)) {
            $lineItemService = new LineItemService();

            $createdLineItems = [];
            foreach ($lineItems as $lineItem) {
                $lineItem = $lineItemService->createLineItem(
                    null,
                    $lineItem->id,
                    $lineItem->price_per_um,
                    $lineItem->qty,
                    $lineItem->pricing_uom,
                    $lineItem->note,
                    $this
                );
                $createdLineItems[] = $lineItem;
            }
            $this->setLineItems($createdLineItems);
        }
    }





    /**
     * @inheritdoc
     */
    public static function displayName(): string
    {
        return 'Order';
    }

    /**
     * @inheritdoc
     */
    public static function pluralDisplayName(): string
    {
        return 'Orders';
    }


    /**
     * Keep this list small: every attribute is written once per order into Craft's shared
     * `searchindex` table. Orders were bloating that table and slowing CP element indexes
     * (Users, Customer Accounts, etc.) that share the same catalog.
     * Obsolete attribute rows should be deleted from searchindex via MySQL after deploy.
     */
    protected static function defineSearchableAttributes(): array
    {
        return ['eclipseOid', 'customerPONumber', 'email', 'phone'];
    }


    /**
     * @inheritdoc
     */
    public function beforeSave(bool $isNew): bool
    {
        $this->calculateTotal();
        return parent::beforeSave($isNew);
    }

    // ...

    public function afterSave(bool $isNew): void
    {
        $orderFields = [
            'eclipseOid' => $this->eclipseOid,
            'userId' => $this->userId,
            'orderedBy' => $this->orderedBy,
            'billToId' => $this->billToId,
            'customerPONumber' => $this->customerPONumber,
            'shippingMethod' => $this->shippingMethod,
            'shipVia' => $this->shipVia,
            'phone' => $this->phone,
            'email' => $this->email,
            'billing_street1' => $this->billing_street1,
            'billing_street2' => $this->billing_street2,
            'billing_city' => $this->billing_city,
            'billing_state' => $this->billing_state,
            'billing_zip' => $this->billing_zip,
            'billing_country' => $this->billing_country,
            'comments' => $this->comments,
            'orderDate' => $this->orderDate,

            'subtotal' => $this->subtotal,
            'totalTax' => $this->totalTax,
            'totalShipping' => $this->totalShipping,
            'total' => $this->total,
        ];

        if ($isNew) {

            $newOrder = array_merge([
                'id' => $this->id,
            ], $orderFields);

            Craft::$app->db->createCommand()
                ->insert(Table::ORDERS, $newOrder)
                ->execute();
        } else {
            Craft::$app->db->createCommand()
                ->update(Table::ORDERS, $orderFields, ['id' => $this->id])
                ->execute();
        }

        $this->_saveGenerations($isNew);
        $this->_saveLineItems($isNew);

        parent::afterSave($isNew);
    }

    public static function find(): OrderQuery
    {
        return new OrderQuery(static::class);
    }

    public function getFieldLayout(): ?FieldLayout
    {
        return Craft::$app->fields->getLayoutByType(Order::class);
    }

    protected static function defineTableAttributes(): array
    {
        return [
            'total' => 'Total',
            'user' => 'Submitted By',
            'customerAccount' => 'Customer Account',
            'customerPONumber' => 'PO Number',
            'orderDate' => 'Order Date',
            'dateUpdated' => 'Last Synced',
        ];
    }

    protected static function defineDefaultTableAttributes(string $source): array
    {
        return ['eclipseOid', 'total', 'customerAccount', 'user', 'orderDate'];
    }

    protected function attributeHtml(string $attribute): string
    {
        switch ($attribute) {
            case 'total':
                return Html::encode(Craft::$app->formatter->asCurrency($this->total));
            case 'user':
                if ($this->user) {
                    $userCpUrl = UrlHelper::cpUrl('users/' . $this->user->id);
                    return "<a href=\"" . $userCpUrl . "\">" . Html::encode($this->user?->username) . "</a>";
                } else {
                    return Html::encode($this->orderedBy ?? '');
                }
            case 'customerAccount':
                $customerAccountCpUrl = UrlHelper::cpUrl('customer-accounts/' . $this->customerAccount?->id);
                return "<a href=\"" . $customerAccountCpUrl . "\">" . Html::encode($this->customerAccount?->title) . "</a>";
            case 'orderDate':
                $orderDate = DateTimeHelper::toDateTime($this->orderDate);
                return Html::encode($orderDate?->format("M d, Y"));
        }

        return parent::attributeHtml($attribute);
    }

    protected static function defineSortOptions(): array
    {
        return [
            [
                'label' => 'Order',
                'orderBy' => 'eclipseOid',
                'attribute' => 'title',
                'defaultDir' => 'desc',
            ],
            [
                'label' => 'Total',
                'orderBy' => 'total',
                'defaultDir' => 'desc',
            ],
            [
                'label' => 'Submitted By',
                'orderBy' => 'userId',
                'attribute' => 'user',
                'defaultDir' => 'desc',
            ],
            [
                'label' => 'Customer Account',
                'orderBy' => 'billToId',
                'attribute' => 'customerAccount',
                'defaultDir' => 'asc',
            ],
            [
                'label' => 'Order Date',
                'orderBy' => 'orderDate',
                'defaultDir' => 'desc',
            ],
            [
                'label' => 'PO Number',
                'orderBy' => 'customerPONumber',
                'defaultDir' => 'asc',
            ],
            [
                'label' => 'Last Synced',
                'orderBy' => 'dateUpdated',
                'defaultDir' => 'desc',
            ],

        ];
    }

    protected static function defineSources(string $context): array
    {
        return [
            [
                'key' => '*',
                'label' => 'All Orders',
                'criteria' => [
                    'withUsers' => true,
                ],
                'defaultSort' => ['orderDate', 'DESC'],
            ],
            [
                'key' => 'web',
                'label' => 'Web Orders',
                'criteria' => [
                    'userId' => '> 0',
                    // 'scheduledSendAfter' => '2024-01-01 00:00:00'
                ],
                'defaultSort' => ['orderDate', 'DESC'],
            ],
        ];
    }



    /**
     * @inheritdoc
     */
    public function canView(User $user): bool
    {
        return $user->can('mcc:view-customer-orders');
    }

    /**
     * @inheritdoc
     */
    public function canDelete(User $user): bool
    {
        return $user->can('mcc:delete-customer-orders');
    }



    protected function cpEditUrl(): ?string
    {
        return UrlHelper::cpUrl('commerce/orders/' . $this->id);
    }


    /**
     * @inheritdoc
     */
    public static function actions(string $source): array
    {
        $actions = [];


        $user = Craft::$app->getUser()->getIdentity();


        // See if they have the required permission
        if ($user->can('mcc:delete-customer-orders')) {
            // Delete
            $actions[] = DeleteOrder::class;
        }

        // Give plugins a chance to modify them
        $event = new RegisterElementActionsEvent([
            'source' => $source,
            'actions' => $actions,
        ]);
        Event::trigger(static::class, self::EVENT_REGISTER_ACTIONS, $event);

        return $event->actions;
    }


    /**
     * @return User|null
     */
    public function getUser()
    {
        if ($this->_user !== null && $this->_user->id == $this->userId) {
            return $this->_user;
        }

        if ($this->userId) {
            $this->user = User::find()
                ->id($this->userId)
                ->one();

            if ($this->_user == null) {
                $this->userId = null;
            }
        }

        return $this->_user;
    }


    /**
     * @param User|null $user
     */
    public function setUser(?User $user)
    {
        if ($user !== null && $user instanceof User) {
            if (!$user->id) {
                throw new InvalidCallException('Customer must have an ID');
            }

            $this->_user = $user;
            $this->userId = $user->id;

            // If the user is changing then we should update the shipping address on the cart

        } else {
            $this->_user = null;
            $this->userId = null;
        }
    }


    /**
     * @return CustomerAccount|null
     */
    public function getCustomerAccount()
    {
        if ($this->_customerAccount !== null && $this->_customerAccount->eclipse_id == $this->billToId) {
            return $this->_customerAccount;
        }

        if ($this->billToId) {
            $this->customerAccount = CustomerAccount::find()
                ->eclipseId($this->billToId)
                ->one();
        }

        return $this->_customerAccount;
    }


    /**
     * @param CustomerAccount|null $customerAccount
     */
    public function setCustomerAccount(?CustomerAccount $customerAccount)
    {
        if ($customerAccount !== null && $customerAccount instanceof CustomerAccount) {
            if (!$customerAccount->eclipse_id) {
                throw new InvalidCallException('Customer Account must have an eclipse ID');
            }

            $this->_customerAccount = $customerAccount;
        } else {
            $this->_customerAccount = null;
        }
    }


    /**
     * @return LineItem[]|null
     */
    public function getLineItems(): array
    {
        if (null === $this->_lineItems) {
            $lineItemService = new LineItemService();
            $lineItems = $this->id ? $lineItemService->getAllLineItemsByOrderId($this->id) : [];
            foreach ($lineItems as $lineItem) {
                $lineItem->setOrder($this);
            }
            $this->_lineItems = $lineItems;
        }

        return $this->_lineItems;
    }

    /**
     * @param LineItem[] $lineItems
     */
    public function setLineItems(array $lineItems)
    {
        $this->_lineItems = [];

        foreach ($lineItems as $lineItem) {
            $lineItem->setOrder($this);
        }

        $this->_lineItems = $lineItems;
    }


    /**
     * @return OrderGeneration[]|null
     */
    public function getGenerations(): array
    {
        if (null === $this->_generations) {
            $generationService = CommerceModule::getInstance()->orderGenerations;
            $generations = $this->eclipseOid ? $generationService->getAllGenerationsByOrderId($this->eclipseOid) : [];
            foreach ($generations as $generation) {
                $generation->setOrder($this);
            }
            $this->_generations = $generations;
        }

        return $this->_generations;
    }

    /**
     * @param OrderGeneration[] $orderGenerations
     */
    public function setGenerations(array $orderGenerations)
    {
        $this->_generations = [];

        foreach ($orderGenerations as $generation) {
            $generation->setOrder($this);

            if ($this->lineItemsDidLoad) {
                // set line items on generations
                $lineItems = array_values(array_filter($this->lineItems, fn ($li) => $li->generationId == $generation->generationId));
                $generation->setLineItems($lineItems);
            }
        }

        $this->_generations = $orderGenerations;
    }

    /**
     * @return ?Entry
     */
    public function getShipBranchLocation(): ?Entry
    {
        if (null === $this->_shipBranchLocation) {
            $this->_shipBranchLocation = Entry::find()
                ->section('stores')
                ->warehouseId($this->shipBranch)
                ->one();
        }

        return $this->_shipBranchLocation;
    }


    /**
     * Updates the generations, including deleting the old ones.
     */
    private function _saveGenerations(bool $isNew)
    {
        // Generationss that are currently in the DB
        $previousGenerations = OrderGenerationRecord::find()
            ->where(['eclipseOid' => $this->eclipseOid])
            ->all();

        $currentGenerationIds = (object)[];

        // Determine the existing generations that will be saved
        foreach ($this->generations as $generation) {
            if (!$generation->generationId) continue;
            $currentGenerationIds->{$generation->generationId} = $generation;
        }

        // Delete any generations that no longer will be saved on this order.
        // Save what craft id to use for each existing order generation
        $previousGenerationsById = (object)[];

        foreach ($previousGenerations as $previousGeneration) {
            if (!$previousGeneration->generationId || isset($currentGenerationIds->{$previousGeneration->generationId})) {
                // Previous generation found in new generation. Store craft ID in slot for this generation ID
                $previousGenerationsById->{$previousGeneration->generationId} = $previousGeneration;
            } elseif ($this->_deleteMissingGenerationsOnSave) {
                // Previous Generation ID is not set on the new generation
                // AND deleteMissingGenerations setting is ON
                $previousGeneration->delete();
            }
        }

        // Create or update generations
        foreach ($this->generations as $generation) {

            // set id to existing order generation, if it exists
            $previousGeneration = $previousGenerationsById->{$generation->generationId} ?? null;
            $generation->setOrder($this); // just in case.

            // Don't run validation as validation of the generation should happen before saving the order
            CommerceModule::getInstance()->orderGenerations->saveOrderGeneration($generation, $previousGeneration, false);
        }
    }

    /**
     * Updates the line items, including deleting the old ones.
     */
    private function _saveLineItems(bool $isNew)
    {
        // Line items that are currently in the DB
        $previousLineItems = LineItemRecord::find()
            ->where(['eclipseOid' => $this->eclipseOid])
            ->all();

        $currentLineItemsByGeneration = (object)[];

        // Determine the existing line items that will be saved
        foreach ($this->lineItems as $lineItem) {
            if (!$lineItem->lineId) continue;
            if (!isset($currentLineItemsByGeneration->{$lineItem->generationId})) $currentLineItemsByGeneration->{$lineItem->generationId} = (object)[];
            $currentLineItemsByGeneration->{$lineItem->generationId}->{$lineItem->lineId} = $lineItem;
        }

        // Delete any line items that no longer will be saved on this order.
        $previousLineItemsIndex = (object)[];
        foreach ($previousLineItems as $previousLineItem) {

            // We are tracking the generation this line item belongs to, but it is not included in the results. Delete!
            $lineItemRemoved =
                isset($currentLineItemsByGeneration->{$previousLineItem->generationId}) &&
                !isset($currentLineItemsByGeneration->{$previousLineItem->generationId}->{$previousLineItem->lineId});

            // Line item is assigned to a generation that has been removed. Delete!
            $lineItemGenerationRemoved =  !!$this->nextGenId && $previousLineItem->generationId >= $this->nextGenId;


            if ($lineItemRemoved || $lineItemGenerationRemoved) {
                // $lineItem = CommerceModule::getInstance()->lineItems->getLineItemById($previousLineItem->id);
                $previousLineItem->delete();
            } else {
                // add to previous line items by generation
                $previousLineItemsIndex->{$previousLineItem->generationId . '_' . $previousLineItem->lineId} = $previousLineItem;
            }
        }

        // Save the line items last, as we know that any possible duplicates are already removed.
        // We also need to re-save any adjustments that didn't have an line item ID for a line item if it's new.
        foreach ($this->getLineItems() as $lineItem) {

            $originalLineItem = $previousLineItemsIndex->{$lineItem->generationId . '_' . $lineItem->lineId} ?? null;
            $lineItem->setOrder($this); // just in case.

            // Don't run validation as validation of the line item should happen before saving the order
            CommerceModule::getInstance()->lineItems->saveLineItem($lineItem, $originalLineItem, false);
        }
    }

    public function getSubtotal(): float
    {
        $subtotal = 0;

        if ($this->eclipseOid) {
            // order has been submitted - get tax and totals from generations
            foreach ($this->generations as $generation) {
                $subtotal += ($generation->subtotal);
            }
        } else {
            // order has NOT been submitted yet - calculate tax and totals from line items
            foreach ($this->lineItems as $lineItem) {
                $subtotal += ($lineItem->price * $lineItem->qty);
            }
        }

        return round($subtotal, 2);
    }

    public function getTotalTax(): float
    {
        if ($this->eclipseOid) {
            // order has been submitted - get tax and totals from generations

            $tax = 0;
            foreach ($this->generations as $generation) {
                $tax += ($generation->totalTax);
            }

            return round($tax, 2);
        } else {
            // order has NOT been submitted yet - calculate tax and totals from line items

            if (str_starts_with($this->shipVia ?? '', 'WC')) {
                // if will-call, use pickup location
                $address = [
                    'city' => $this->shipBranchLocation?->address?->city,
                    'state' => $this->shipBranchLocation?->address?->state,
                    'zip' => $this->shipBranchLocation?->address?->zip,
                    'country' => $this->shipBranchLocation?->address?->country,
                ];
            } else {
                // get address from shipping address
                $address = [
                    'city' => $this->city,
                    'state' => $this->state,
                    'zip' => $this->zip,
                    'country' => $this->country,
                ];
            }

            $trs = new TaxRateService();
            $taxRate = $trs->getTaxRate($address);

            return round($this->subtotal * $taxRate, 2);
        }
    }
    public function getTotalShipping(): float
    {
        if ($this->eclipseOid) {
            // order has been submitted - get tax and totals from generations

            $shipping = 0;
            foreach ($this->generations as $generation) {
                $shipping += ($generation->totalShipping);
            }

            return round($shipping, 2);
        } else {
            // order has NOT been submitted yet - calculate tax and totals from line items
            return round($this::SHIPPING_COST, 2);
        }
    }

    public function getUserEmail(): string
    {
        return $this->user?->email;
    }

    public function getShippingAddress(): object
    {
        $multiline = [
            "$this->street1",
            "$this->city, $this->state $this->zip"
        ];

        if ($this->street2) {
            array_splice($multiline, 1, 0, "$this->street2");
        }

        return (object) [
            'street1' => $this->street1,
            'street2' => $this->street2,
            'city' => $this->city,
            'state' => $this->state,
            'zip' => $this->zip,
            'country' => $this->country,
            'multiline' => $multiline,
        ];
    }

    public function getBillingAddress(): object
    {
        $multiline = [
            "$this->billing_street1",
            "$this->billing_city, $this->billing_state $this->billing_zip"
        ];

        if ($this->billing_street2) {
            array_splice($multiline, 1, 0, "$this->billing_street2");
        }

        return (object) [
            'street1' => $this->billing_street1,
            'street2' => $this->billing_street2,
            'city' => $this->billing_city,
            'state' => $this->billing_state,
            'zip' => $this->billing_zip,
            'country' => $this->billing_country,
            'multiline' => $multiline,
        ];
    }

    public function getOrderStatusName(): string
    {
        if (!$this->orderStatus) return '';
        $status = OrderStatus::find()
            ->handle($this->orderStatus)
            ->cache()
            ->one();

        return $status?->title ?? $this->orderStatus;
    }

    public function calculateTotal(): self
    {
        $this->total = $this->subtotal + $this->totalTax + $this->totalShipping;
        return $this;
    }

    /**
     * @return  self
     */
    public function deleteMissingGenerationsOnSave(): self
    {
        $this->_deleteMissingGenerationsOnSave = true;

        return $this;
    }

    /**
     * Sets the shipVia value on the order, and applies ship branch logic accordingly
     * @param   string  $shipViaId
     * @return self
     */
    public function setShipVia(string $shipViaId) {
        $this->shipVia = $shipViaId;

        $shipVia = ShipVia::find()
            ->title($shipViaId)
            ->one();

        // override logic for ship branch
        // if ( preg_match('/^OUR TRUCK \d+$/', $shipViaId) || $shipViaId == "OUR TRUCK" ) {
        if ( $shipVia && $shipVia->storeSelector->one() && $shipVia->overrideUserShipBranch ) {
            $this->shipBranch = $shipVia->storeSelector->one()->warehouseId;
        }
        
        return $this;
    }
}
