<?php
namespace modules\midcitycommerce\elements\db;

use craft\db\Query;
use craft\db\QueryAbortedException;
use craft\elements\User;
use craft\helpers\Db;
use Exception;
use modules\customeraccounts\elements\CustomerAccount;
use modules\midcitycommerce\CommerceModule;
use modules\midcitycommerce\db\Table;
use modules\midcitycommerce\models\OrderGeneration;
use modules\midcitycommerce\records\OrderGeneration as OrderGenerationRecord;
use yii\db\Connection;
use yii\db\QueryInterface;

class OrderGenerationQuery extends Query
{
    const PAGE_SIZE_DEFAULT = 10;
    const TABLE = 'commerce_order_generations';

    public $id;
    public $eclipseOid;
    public $eclipseOidSearch;
    public $productId;
    public $generationId;
    public $refNumbers;
    public $refId;
    public $poNumber;
    public $billTo;
    public $status;
    public $createdBefore;
    public $createdAfter;
    public $createdOn;


    // /**
    //  * @var Query|null The query object created by [[prepare()]]
    //  * @see prepare()
    //  */
    // public ?Query $query = null;


    /**
     * @var bool Whether to return each element as an array. If false (default), an object
     * of OrderGeneration will be created to represent each element.
     * @used-by asArray()
     */
    public bool $asArray = false;

    /**
     * @inheritdoc
     * @used-by orderBy()
     * @used-by addOrderBy()
     */
    public $orderBy = '';


    /**
     * @var bool Eager loads all relational data (users, line items, product data) for the resulting orders.
     */
    public $withAll;

    /**
     * @var bool Eager loads the line items on the resulting orders.
     */
    public $withLineItems;

    /**
     * @var bool Eager loads the line items on the resulting orders.
     */
    public $withLineItemProductResource;

    // QueryInterface Methods


    /**
     * Constructor
     *
     * @param array $config Configurations to be applied to the newly created query object
     */
    public function __construct( array $config = [])
    {
        parent::__construct($config);
        $this->from = [static::TABLE];


        // // select all settable fields, plus id and dates
        // $select = [
        //     static::TABLE . '.id',        
        //     static::TABLE . '.dateCreated',
        //     static::TABLE . '.dateUpdated',    
        // ];
        
        // foreach(OrderGenerationRecord::SETTABLE_FIELDS as $field) {
        //     $select[] = static::TABLE . '.' . $field;
        // }

        // // select columns
        // $this->select($select);

    }



    // ============================================== //
    // =============== Filter Methods =============== //
    // ============================================== //


    /**
     * @inheritdoc
     * @uses $id
     * @return static
     */
    public function id($value): self
    {
        $this->id = $value;
        return $this;
    }

    /**
     * @uses $eclipseOid
     * @return static
     */
    public function eclipseOid($value): self
    {
        $this->eclipseOid = $value;
        $this->eclipseOidSearch = null;
        return $this;
    }

    /**
     * @uses $eclipseOidSearch
     * @return static
     */
    public function eclipseOidSearch($value): self
    {
        $this->eclipseOidSearch = $value;
        $this->eclipseOid = null;
        return $this;
    }

    /**
     * @uses $productId
     * @return static
     */
    public function productId($value): self
    {
        $this->productId = $value;
        return $this;
    }

    /**
     * @uses $generationId
     * @return static
     */
    public function generationId($value): self
    {
        $this->generationId = $value;
        return $this;
    }

    /**
     * @uses $refNumbers
     * @return static
     */
    public function refNumbers(array $value): self
    {
        $this->refNumbers = $value;
        return $this;
    }

    /**
     * @uses $refId
     * @return static
     */
    public function refId($value): self
    {
        $this->refId = $value;
        return $this;
    }

    /**
     * @uses $poNumber
     * @return static
     */
    public function poNumber($value): self
    {
        $this->poNumber = $value;
        return $this;
    }

    public function billTo($value): self
    {
        if (is_int($value) || is_string($value)) {
            $this->billTo = $value;
        } elseif ($value instanceof CustomerAccount) {
            $this->billTo = $value->eclipse_id;
        }
        return $this;
    }

    public function status($value): self
    {
        $this->status = $value;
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


    /**
     * @inheritdoc
     * @uses $orderBy
     * @return static
     */
    public function orderBy($columns): self
    {
        parent::orderBy($columns);

        // If $columns normalizes to an empty array, just set it to null
        if ($this->orderBy === []) {
            $this->orderBy = null;
        }

        return $this;
    }

    /**
     * @inheritdoc
     * @uses $orderBy
     * @return static
     */
    public function addOrderBy($columns): self
    {
        // If orderBy is an empty, non-null value (leaving it up to the element query class to decide),
        // then treat this is an orderBy() call.
        if (isset($this->orderBy) && empty($this->orderBy)) {
            $this->orderBy = null;
        }

        parent::addOrderBy($columns);

        // If $this->>orderBy is empty, just set it to null
        if ($this->orderBy === []) {
            $this->orderBy = null;
        }

        return $this;
    }



    /**
     * @inheritdoc
     * @uses $asArray
     * @return static
     */
    public function asArray(bool $value = true): self
    {
        $this->asArray = $value;
        return $this;
    }


    // ============================================== //
    // ================= Pagination ================= //
    // ============================================== //

    /**
     * Should be called instead of all() or one(), after query is fully built
     * @param int   $page    [optional] - current page of pagination (defaults to 1)
     * @param int   $perPage [optional] - orders to be displayed on each page (defaults to 10)
     * @return object        pagination object - access generations from $obj->items.
     */
    public function paginate(?int $page = null, $perPage = null): object {
        if (!$page || $page < 1) $page = 1;
        $perPage = $perPage ?? $this::PAGE_SIZE_DEFAULT;

        $query = $this;

        $total = $query
            // ->cache()
            ->count();

        $generations = $query
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            // ->cache()
            ->all();


        $generations = array_values($generations);


        return (object) [
            'items' => $generations,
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



    // ============================================== //
    // ============= Population Methods ============= //
    // ============================================== //


    /**
     * @inheritdoc
     * @return OrderGeneration|array|null
     */
    public function one($db = null): ?OrderGeneration
    {
        $result = parent::one($db);
        if (!$result) return null;

        $result = $this->populate([$result]);
        return reset($result) ?: null;
    }

    /**
     * @inheritdoc
     */
    public function populate($rows): array
    {
        $rows = parent::populate($rows);
        $generations = [];

        // populate models
        if ($this->asArray) return $rows;

        foreach($rows as $row) {
            $generations[] = $this->_createElement($row);
        }


        // Eager-load anything?
        if (!empty($generations) && !$this->asArray) {

            // Eager-load line items?
            if ($this->withLineItems === true || $this->withAll) {
                $loadProductResources = ($this->withLineItemProductResource === true || $this->withAll);
                CommerceModule::getInstance()->lineItems->eagerLoadLineItemsForGenerations($generations, $loadProductResources);
            }
        }

        return $generations;

    }

    /**
     * @inheritdoc
     * @throws QueryAbortedException if it can be determined that there won’t be any results
     */
    public function prepare($builder): Query
    {

        // Build the query
        // ---------------------------------------------------------------------


        // set search params
        if ($this->id) {
            $this->andWhere(Db::parseNumericParam(static::TABLE . '.id', $this->id));
        }

        if ($this->eclipseOid) {
            $this->andWhere(Db::parseParam(static::TABLE . '.eclipseOid', $this->eclipseOid, "=", true));
        } elseif ($this->eclipseOidSearch) {
            $this->andWhere(Db::parseParam(static::TABLE . '.eclipseOid', $this->eclipseOidSearch, "LIKE", true));
        }

        if ($this->productId) {

            $genTable = Table::rawTableName(Table::ORDER_GENERATIONS);
            $this->innerJoin(['lineitems' => Table::LINEITEMS], "$genTable.eclipseOid = lineitems.eclipseOid AND $genTable.generationId = lineitems.generationId");
            $this->andWhere(Db::parseParam('lineitems.productId', $this->productId));

            $this->select("$genTable.*");
            $this->groupBy("$genTable.id");
        }

        if ($this->generationId) {
            $this->andWhere(Db::parseParam(static::TABLE . '.generationId', $this->generationId));
        }

        if ($this->refId) {
            $this->andWhere([
                'OR',
                Db::parseParam(static::TABLE . '.invoiceNumber', $this->refId),
                [
                    'AND',
                    [static::TABLE . '.invoiceNumber' => null],
                    Db::parseParam(static::TABLE . '.generationId', $this->refId)
                ]
            ]);
            // $this->andWhere(Db::parseParam(static::TABLE . '.generationId', $this->refId));
        }

        if ($this->status) {
            $this->andWhere(Db::parseParam(static::TABLE . '.status', $this->status));
        }

        if ($this->poNumber) {
            $this->andWhere(Db::parseParam(static::TABLE . '.poNumber', $this->poNumber, "LIKE", true));
        }

        if ($this->billTo) {
            $this->andWhere(Db::parseParam(static::TABLE . '.billToId', $this->billTo));
        }

        // Date Queries
        if ($this->createdBefore) {
            $this->andWhere(Db::parseDateParam(static::TABLE . '.orderDate', $this->createdBefore, '<='));
        }

        if ($this->createdAfter) {
            $this->andWhere(Db::parseDateParam(static::TABLE . '.orderDate', $this->createdAfter, '>='));
        }

        if ($this->createdOn) {
            // $this->andWhere(Db::parseDateParam(static::TABLE . '.orderDate', $this->createdOn, '<'));
        }

        // search specific refNumbers
        if ($this->refNumbers) {

            $refNumberQuery = ['OR'];
            foreach ($this->refNumbers as $ref) {
                if (str_contains($ref, '.')) {
                    // invoice
                    $search = explode('.', $ref);
                    if (count($search) < 2) continue;

                    $refNumberQuery[] = [
                        'AND',
                        Db::parseParam(static::TABLE . '.eclipseOid', $search[0]),
                        Db::parseParam(static::TABLE . '.invoiceNumber', $search[1]),
                    ];

                } else if (str_contains($ref, '-')) {
                    // open order / bid
                    $search = explode('-', $ref);
                    if (count($search) < 2) continue;

                    $refNumberQuery[] = [
                        'AND',
                        Db::parseParam(static::TABLE . '.eclipseOid', $search[0]),
                        [static::TABLE . '.invoiceNumber' => null],
                        Db::parseParam(static::TABLE . '.generationId', $search[1]),
                    ];

                }
            }

            $this->andWhere( $refNumberQuery );
        }

        $this->_applyOrderBy();
        
        return $this;
    }


    /**
     * @inheritdoc
     */
    public function count($q = '*', $db = null): bool|int|string|null
    {
        $subquery = clone $this;
        $query = (new Query())
            ->select('COUNT(*)')
            ->from(['subquery' => $subquery]);

        return $query->scalar();
    }


    /**
     * @param $row
     * @return OrderGeneration
     */
    private function _createElement($row): OrderGeneration {
        return new OrderGeneration($row);
    }

    private function _applyOrderBy() {
        // Normalize the orderBy param in case it was set directly
        if (empty($this->orderBy)) return;

        if (!is_array($this->orderBy)) {
            $this->orderBy = [$this->orderBy];
        }

        $orderKeys = array_keys($this->orderBy);

        // secondary sort by eclipse OID and generation ID if not already sorting
        if (!in_array('eclipseOid', $orderKeys)) {
            $this->addOrderBy('eclipseOid DESC');
        }
        if (!in_array('generationId', $orderKeys)) {
            $this->addOrderBy('generationId DESC');
        }

        $this->orderBy = parent::normalizeOrderBy($this->orderBy);

        $this->orderBy($this->orderBy);
    }

}