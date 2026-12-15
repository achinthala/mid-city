<?php
namespace modules\midcitycommerce\elements\db;

use craft\db\Query;
use modules\midcitycommerce\models\ProductBulkEdit;

class BulkEditHistoryQuery extends Query
{
    const TABLE = 'mc_bulk_edits';

    /**
     * @var bool Whether to return each element as an array. If false (default), an object
     * of ProductBulkEdit will be created to represent each element.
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
     * @return ProductBulkEdit|array|null
     */
    public function one($db = null): ?ProductBulkEdit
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
     * @return ProductBulkEdit
     */
    private function _createElement($row): ProductBulkEdit {
        return new ProductBulkEdit($row);
    }
    
}