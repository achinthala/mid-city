<?php

namespace modules\midcitycommerce\fields;

use craft\fields\BaseRelationField;
use modules\midcitycommerce\elements\OrderStatus;

class OrderStatuses extends BaseRelationField
{
    public static function displayName(): string
    {
        return 'Order Statuses';
    }
    
    static function elementType(): string
    {
        return OrderStatus::class;
    }

    /**
     * @inheritdoc
     */
    public static function icon(): string
    {
        return 'check-double';
    }


    public static function defaultSelectionLabel(): string
    {
        return 'Add an Order Status';
    }
}
