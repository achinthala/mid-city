<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace modules\customapi\records;

use craft\db\ActiveRecord;
use modules\customapi\elements\Product;
use yii\db\ActiveQueryInterface;

/**
 * Product Specification Index record.
 *
 * @property int $elementId
 * @property string $attribute
 * @property string $value
 * @property Product $product
 */
class ProductSpecification extends ActiveRecord
{
    /**
     * @inheritdoc
     */
    public static function tableName(): string
    {
        return "{{%mc_product_specification_index}}";
    }

    /**
     * @return ActiveQueryInterface
     */
    public function getProduct(): ActiveQueryInterface
    {
        return $this->hasOne(Product::class, ['id' => 'elementId']);
    }
}
