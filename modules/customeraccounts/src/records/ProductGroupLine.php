<?php

namespace modules\customeraccounts\records;

use craft\db\ActiveRecord;
use modules\customapi\elements\Product;
use modules\customeraccounts\elements\ProductGroup;
use yii\db\ActiveQueryInterface;

/**
 * Product Group record.
 *
 * @property int $id
 * @property integer $groupId
 * @property ProductGroup $group
 * @property integer $itemId
 * @property Product $product
 * @property integer $productId
 * @property integer $qty
 * @property string $unit
 * @property integer $position
 */
class ProductGroupLine extends ActiveRecord
{
    const SETTABLE_FIELDS = [
        'groupId',
        'itemId',
        'productId',
        'qty',
        'unit',
        'position',
    ];

    /**
     * @inheritdoc
     */
    public static function tableName(): string
    {
        return 'mc_product_group_lines';
    }

    /**
     * @return ActiveQueryInterface
     */
    public function getGroup(): ActiveQueryInterface
    {
        return $this->hasOne(ProductGroup::class, ['id' => 'groupId']);
    }

    /**
     * @return ActiveQueryInterface
     */
    public function getProduct(): ActiveQueryInterface
    {
        return $this->hasOne(Product::class, ['id' => 'itemId']);
    }
}
