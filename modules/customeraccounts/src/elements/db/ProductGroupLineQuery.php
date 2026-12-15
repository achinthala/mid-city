<?php
namespace modules\customeraccounts\elements\db;

use craft\db\Query;
use craft\helpers\Db;
use modules\customeraccounts\elements\ProductGroup;
use modules\customeraccounts\models\ProductGroupLine;
use yii\db\QueryBuilder;

class ProductGroupLineQuery extends Query
{
    const TABLE = 'mc_product_group_lines';

    /**
     * @var bool Whether to return each element as an array. If false (default), an object
     * of ProductBulkEdit will be created to represent each element.
     * @used-by asArray()
     */
    public bool $asArray = false;

    public $productGroup;
    public $itemId;
    public $productId;


    /**
     * Constructor
     *
     * @param array $config Configurations to be applied to the newly created query object
     */
    public function __construct( array $config = [])
    {
        parent::__construct($config);
        $this->from = [static::TABLE];
    }



    public function productGroup($value): self
    {
        $this->productGroup = $value;
        return $this;
    }

    public function itemId($value): self
    {
        // Can only have product or item, not both
        $this->productId = null;
        $this->itemId = $value;
        return $this;
    }

    public function productId($value): self
    {
        // Can only have product or item, not both
        $this->itemId = null;
        $this->productId = $value;
        return $this;
    }
    



    // ============================================== //
    // ============= Population Methods ============= //
    // ============================================== //


    /**
     * @inheritdoc
     */
    public function populate($groups): array
    {
        $groups = parent::populate($groups);


        if (empty($groups)) return [];
        if ($this->asArray) return $groups;

        $groups = array_map(function($group) {
            return $this->_createElement($group);
        }, $groups);

        return $groups;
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



    public function prepare($query)
    {
        if ($this->productGroup) {

            if ($this->productGroup instanceof ProductGroup) {
                $groupId = $this->productGroup->id;
            } else {
                $groupId = $this->productGroup;
            }
            
            $this->andWhere(Db::parseParam(static::TABLE . '.groupId', $groupId));
        }
        if ($this->itemId) {
            $this->andWhere(Db::parseParam(static::TABLE . '.itemId', $this->itemId));
        } elseif ($this->productId) {
            $this->andWhere(Db::parseParam(static::TABLE . '.productId', $this->productId));
        }

        return parent::prepare($this);
    }



    /**
     * @param $row
     * @return ProductGroupLine
     */
    private function _createElement($group): ProductGroupLine {
        return new ProductGroupLine($group);
    }

}