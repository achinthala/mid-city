<?php
namespace modules\customeraccounts\elements\db;

use craft\elements\db\ElementQuery;
use craft\helpers\Db;
use modules\customeraccounts\services\ProductGroupLineService;

class ProductGroupQuery extends ElementQuery
{
    const PAGE_SIZE_DEFAULT = 10;
    const TABLE = 'mc_product_groups';

    public $name;
    public $nameSearch;
    public $category;
    public $accountId;
    public $ownerId;
    public $userId;

    /**
     * @var bool Eager loads the lines on the resulting groups.
     */
    public $withLines;

    /**
     * @var bool Eager loads the product resources for lines on the group
     */
    public $withProductResource = false;


    public function name($value): self
    {
        $this->name = $value;
        return $this;
    }

    public function nameSearch($value): self
    {
        $this->nameSearch = $value;
        return $this;
    }

    public function category($value): self
    {
        $this->category = $value;
        return $this;
    }

    public function accountId($value): self
    {
        $this->accountId = $value;
        return $this;
    }

    public function ownerId($value): self
    {
        $this->ownerId = $value;
        return $this;
    }

    public function visibleTo($userId): self {
        // Set the user querying, to determine permissions filtering
        $this->userId = $userId;
        return $this;
    }


    /**
     * Eager loads the lines on the resulting groups.
     *
     * | bool | `true` to eager-load, `false` to not eager load.
     *
     * @param bool|null $value The property value
     * @return static self reference
     *
     * @used-by withLines()
     */
    public function withLines($value = true)
    {
        $this->withLines = $value;

        return $this;
    }

    /**
     * Eager loads the products resource on the resulting groups.
     *
     * | bool | `true` to eager-load, `false` to not eager load.
     *
     * @param bool|null $value The property value
     * @return static self reference
     *
     * @used-by withProductResource()
     */
    public function withProductResource($value = true)
    {
        $this->withProductResource = $value;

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
        $groups = parent::populate($rows);

        // Eager-load anything?
        if (!empty($groups) && !$this->asArray) {

            // Eager-load lines?
            if ($this->withLines === true ) {
                // TODO - eager load lines
                $pgls = new ProductGroupLineService();
                $pgls->eagerLoadLinesForProductGroups($groups, $this->withProductResource);
            }
        }

        return $groups;
    }


    protected function beforePrepare(): bool
    {
        // join in the product groups table
        $this->joinElementTable(static::TABLE);

        // select columns 
        $this->query->select([
            static::TABLE . '.id',
            static::TABLE . '.name',
            static::TABLE . '.category',
            static::TABLE . '.accountId',
            static::TABLE . '.ownerId',
            static::TABLE . '.private',
            static::TABLE . '.description',
            static::TABLE . '.dateCreated',
            static::TABLE . '.dateUpdated',
        ]);

        if ($this->name) {
            $this->subQuery->andWhere(Db::parseParam(static::TABLE . '.name', $this->name));
        }
        if ($this->nameSearch) {
            $this->subQuery->andWhere(Db::parseParam(static::TABLE . '.name', $this->nameSearch, 'LIKE'));
        }
        if ($this->category) {
            $this->subQuery->andWhere(Db::parseParam(static::TABLE . '.category', $this->category));
        }
        if ($this->accountId) {
            $this->subQuery->andWhere(Db::parseParam(static::TABLE . '.accountId', $this->accountId));
        }
        if ($this->ownerId) {
            $this->subQuery->andWhere(Db::parseParam(static::TABLE . '.ownerId', $this->ownerId));
        }

        if ($this->userId) {
            // filter private or ownership
            $this->subQuery->andWhere([
                'OR',
                Db::parseParam(static::TABLE . '.private', false),
                Db::parseParam(static::TABLE . '.ownerId', $this->userId)
            ]);
        }

        return parent::beforePrepare();
    }

}