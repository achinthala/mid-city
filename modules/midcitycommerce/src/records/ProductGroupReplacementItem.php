<?php

/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace modules\midcitycommerce\records;

use craft\db\ActiveRecord;
use modules\customeraccounts\records\ProductGroupLine;
use modules\midcitycommerce\db\Table;
use yii\db\ActiveQueryInterface;

/**
 * Product Group Replacement Item record.
 *
 * @property int $id
 * @property int $replacementId
 * @property ?int $productGroupLineId
 * @property string $originalUom
 * @property string $newUom
 * @property ?string $uid
 * @property DateTime $dateCreated
 * @property DateTime $dateUpdated
 */
class ProductGroupReplacementItem extends ActiveRecord
{
    const SETTABLE_FIELDS = [
        'replacementId',
        'productGroupLineId',
        'originalUom',
        'newUom',
    ];


    /**
     * @inheritdoc
     */
    public static function tableName(): string
    {
        return Table::PRODUCT_GROUP_REPLACEMENT_ITEMS;
    }

    /**
     * @return ActiveQueryInterface
     */
    public function getProductGroupLine(): ActiveQueryInterface
    {
        return $this->hasOne(ProductGroupLine::class, ['id' => 'productGroupLineId']);
    }
}
