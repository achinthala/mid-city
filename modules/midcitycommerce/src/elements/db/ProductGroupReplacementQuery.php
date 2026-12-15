<?php
namespace modules\midcitycommerce\elements\db;

use craft\db\Query;
use modules\midcitycommerce\models\ProductGroupReplacement;

class ProductGroupReplacementQuery extends Query
{
    const TABLE = 'mc_product_group_replacement';

    /**
     * @var bool Whether to return each element as an array. If false (default), an object
     * of ProductGroupReplacement will be created to represent each element.
     * @used-by asArray()
     */
    public bool $asArray = false;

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



    /**
     * @inheritdoc
     * @return ProductGroupReplacement|array|null
     */
    public function one($db = null): ?ProductGroupReplacement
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

        if (empty($rows)) return [];
        if ($this->asArray) return $rows;

        $rows = array_map(function($row) {
            return $this->_createElement($row);
        }, $rows);

        return $rows;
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


    /**
     * @param $row
     * @return ProductGroupReplacement
     */
    private function _createElement($row): ProductGroupReplacement {
        return new ProductGroupReplacement($row);
    }
    
}