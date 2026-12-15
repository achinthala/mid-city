<?php
namespace modules\midcitycommerce\elements\db;

use craft\db\Query;
use craft\elements\db\ElementQuery;
use craft\elements\User;
use craft\helpers\Db;
use modules\midcitycommerce\CommerceModule;

class OrderQuery extends ElementQuery
{
    const PAGE_SIZE_DEFAULT = 10;
    const TABLE = 'commerce_orders';

    public $userId;
    public $billToId;
    public $eclipseOid;
    public $createdBefore;
    public $createdAfter;
    public $createdOn;


    /**
     * @var bool Eager loads all relational data (users, line items, product data) for the resulting orders.
     */
    public $withAll;

    /**
     * @var bool Eager loads the line items on the resulting orders.
     */
    public $withLineItems;

    /**
     * @var bool Eager loads the generations on the resulting orders.
     */
    public $withGenerations;

    /**
     * @var bool Eager loads the line items on the resulting orders.
     */
    public $withLineItemProductResource;

    /**
     * @var bool Eager loads the users on the resulting orders.
     */
    public $withUsers;


    // ============================================== //
    // =============== Filter Methods =============== //
    // ============================================== //

    public function user($value): self
    {
        if (is_int($value) || is_string($value)) {
            $this->userId = $value;
        } elseif ($value instanceof User) {
            $this->userId = $value->id;
        }
        return $this;
    }

    public function eclipseOid($value): self
    {
        $this->eclipseOid = $value;
        return $this;
    }

    public function billToId($value): self
    {
        $this->billToId = $value;
        return $this;
    }

    public function created($arr): self
    {
        if (!is_array($arr)) return $this;

        if (array_key_exists('before', $arr)) {
            $this->createdBefore = $arr['before'];
        }

        if (array_key_exists('on', $arr)) {
            $this->createdOn = $arr['on'];
        }

        if (array_key_exists('after', $arr)) {
            $this->createdAfter = $arr['after'];
        }

        return $this;
    }


    // ============================================== //
    // ================= Pagination ================= //
    // ============================================== //

    /**
     * Should be called instead of all() or one(), after query is fully built
     * @param int   $page    [optional] - current page of pagination (defaults to 1)
     * @param int   $perPage [optional] - orders to be displayed on each page (defaults to 10)
     * @return object        pagination object - access orders from $obj->items.
     */
    public function paginate(?int $page = null, $perPage = null): object {
        if (!$page || $page < 1) $page = 1;
        $perPage = $perPage ?? $this::PAGE_SIZE_DEFAULT;
        $query = $this;

        $total = $query
            // ->cache()
            ->count();

        $orders = $query
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            // ->cache()
            ->all();

        $orders = array_values($orders);


        return (object) [
            'items' => $orders,
            'currentPage' => $page,
            'perPage' => $perPage,
            'total' => intval($total),
            'totalPages' => ceil($total / $perPage)
        ];
    }


    // ============================================== //
    // =============== Eager Loading ================ //
    // ============================================== //

    /**
     * Eager loads all relational data (users, line items, product data) for the resulting orders.
     *
     * Possible values include:
     *
     * | Value | Fetches users, line items, line item products
     * | - | -
     * | bool | `true` to eager-load, `false` to not eager load.
     *
     * @param bool|null $value The property value
     * @return static self reference
     *
     * @used-by withAll()
     */
    public function withAll($value = true)
    {
        $this->withAll = $value;

        return $this;
    }


    /**
     * Eager loads the line items on the resulting orders.
     *
     * | bool | `true` to eager-load, `false` to not eager load.
     *
     * @param bool|null $value The property value
     * @return static self reference
     *
     * @used-by withLineItems()
     */
    public function withLineItems($value = true)
    {
        $this->withLineItems = $value;

        return $this;
    }

    /**
     * Eager loads the generations on the resulting orders.
     *
     * | bool | `true` to eager-load, `false` to not eager load.
     *
     * @param bool|null $value The property value
     * @return static self reference
     *
     * @used-by withGenerations()
     */
    public function withGenerations($value = true)
    {
        $this->withGenerations = $value;

        return $this;
    }

    /**
     * Eager loads the line items with associated product data.
     *
     * | bool | `true` to eager-load, `false` to not eager load.
     *
     * @param bool|null $value The property value
     * @return static self reference
     *
     * @used-by withLineItemProductResource()
     */
    public function withLineItemProductResource($value = true)
    {
        $this->withLineItemProductResource = $value;

        return $this;
    }

    /**
     * Eager loads the users on the resulting orders.
     *
     * | bool | `true` to eager-load, `false` to not eager load.
     *
     * @param bool|null $value The property value
     * @return static self reference
     *
     * @used-by withUsers()
     */
    public function withUsers($value = true)
    {
        $this->withUsers = $value;

        return $this;
    }




    // ============================================== //
    // ============= Population Methods ============= //
    // ============================================== //


    /**
     * @inheritdoc
     */
    public function populate($rows): array
    {
        $orders = parent::populate($rows);

        // Eager-load anything?
        if (!empty($orders) && !$this->asArray) {

            // Eager-load line items?
            if ($this->withLineItems === true || $this->withAll) {
                CommerceModule::getInstance()->lineItems->eagerLoadLineItemsForOrders($orders, $this->withLineItemProductResource === true || $this->withAll);
            }

            // Eager-load generations?
            if ($this->withGenerations === true || $this->withAll) {
                CommerceModule::getInstance()->orderGenerations->eagerLoadGenerationsForOrders($orders);
            }

            // Eager-load users?
            if ($this->withUsers === true || $this->withAll) {
                CommerceModule::getInstance()->orders->eagerLoadUsersForOrders($orders);
            }
        }

        return $orders;
    }


    protected function beforePrepare(): bool
    {
        // join in the customer orders table
        $this->joinElementTable(static::TABLE);
        // $this->joinElementTable('users');

        // select columns
        $this->query->select([
            static::TABLE . '.id',
            static::TABLE . '.eclipseOid',
            static::TABLE . '.userId',
            static::TABLE . '.orderedBy',
            static::TABLE . '.billToId',
            static::TABLE . '.customerPONumber',
            static::TABLE . '.total',
            // static::TABLE . '.shippingMethod',
            static::TABLE . '.phone',
            static::TABLE . '.email',
            static::TABLE . '.billing_street1',
            static::TABLE . '.billing_street2',
            static::TABLE . '.billing_city',
            static::TABLE . '.billing_state',
            static::TABLE . '.billing_zip',
            static::TABLE . '.billing_country',
            static::TABLE . '.comments',
            static::TABLE . '.orderDate',
            static::TABLE . '.dateCreated',
            static::TABLE . '.dateUpdated',
        ]);

        if ($this->id) {
            $this->subQuery->andWhere(Db::parseParam(static::TABLE . '.id', $this->id));
        }

        if ($this->eclipseOid) {
            $this->subQuery->andWhere(Db::parseParam(static::TABLE . '.eclipseOid', $this->eclipseOid, "=", true));
        }

        if ($this->userId) {
            $this->subQuery->andWhere(Db::parseParam(static::TABLE . '.userId', $this->userId));
        }

        if ($this->billToId) {
            $this->subQuery->andWhere(Db::parseParam(static::TABLE . '.billToId', $this->billToId));
        }

        // Date Queries
        if ($this->createdBefore) {
            $this->subQuery->andWhere(Db::parseDateParam(static::TABLE . '.dateCreated', $this->createdBefore, '<='));
        }

        if ($this->createdAfter) {
            $this->subQuery->andWhere(Db::parseDateParam(static::TABLE . '.dateCreated', $this->createdAfter, '>='));
        }

        if ($this->createdOn) {
            // $this->subQuery->andWhere(Db::parseDateParam(static::TABLE . '.dateCreated', $this->createdOn, '<'));
        }

        return parent::beforePrepare();
    }

}