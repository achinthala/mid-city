<?php

/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace modules\midcitycommerce\records;

use craft\db\ActiveRecord;
use modules\midcitycommerce\db\Table;
use yii\db\ActiveQueryInterface;

/**
 * Product Bulk Edit record.
 *
 * @property int $id
 * @property int $originalItemId
 * @property int $newItemId
 * @property int $itemsUpdated
 * @property bool $emailSent
 * @property ?string $emailBody
 * @property bool $reverted
 * @property ?string $uid
 * @property DateTime $dateCreated
 * @property DateTime $dateUpdated
 */
class ProductGroupReplacement extends ActiveRecord
{
    const SETTABLE_FIELDS = [
        'originalItemId',
        'newItemId',
        'itemsUpdated',
        'emailSent',
        'emailBody',
        'reverted',
    ];


    /**
     * @inheritdoc
     */
    public static function tableName(): string
    {
        return Table::PRODUCT_GROUP_REPLACEMENT;
    }

    /**
     * @return ActiveQueryInterface
     */
    public function getReplacementItems(): ActiveQueryInterface
    {
        return $this->hasMany(ProductGroupReplacementItem::class, ['replacementId' => 'id']);
    }
}
