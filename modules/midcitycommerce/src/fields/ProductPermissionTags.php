<?php

namespace modules\midcitycommerce\fields;

use Craft;
use craft\base\ElementInterface;
use craft\fields\BaseRelationField;
use modules\midcitycommerce\elements\ProductPermissionTag;

class ProductPermissionTags extends BaseRelationField
{
    public static function displayName(): string
    {
        return 'Product Certification Tags';
    }
    
    static function elementType(): string
    {
        return ProductPermissionTag::class;
    }

    /**
     * @inheritdoc
     */
    public static function icon(): string
    {
        return 'hand';
    }

    public static function defaultSelectionLabel(): string
    {
        return 'Add a Certification Tag';
    }
}
