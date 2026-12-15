<?php

/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace modules\midcitycommerce\records;

use craft\db\ActiveRecord;
use modules\midcitycommerce\db\Table;

/**
 * Product Bulk Edit record.
 *
 * @property int $id
 * @property ?string $notice
 * @property ?string $permissionTags
 * @property ?string $permissionTagsMethod
 * @property ?string $mcInput
 * @property ?string $mcSkipped
 * @property ?string $itemsUpdated
 * @property ?string $uid
 * @property DateTime $dateCreated
 * @property DateTime $dateUpdated
 */
class ProductBulkEdit extends ActiveRecord
{
    const SETTABLE_FIELDS = [
        'notice',
        'permissionTags',
        'permissionTagsMethod',
        'mcInput',
        'mcSkipped',
        'itemsUpdated',
    ];


    /**
     * @inheritdoc
     */
    public static function tableName(): string
    {
        return Table::BULK_EDITS;
    }
}
