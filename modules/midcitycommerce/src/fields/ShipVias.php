<?php

namespace modules\midcitycommerce\fields;

use craft\fields\BaseRelationField;
use modules\midcitycommerce\elements\ShipVia;

class ShipVias extends BaseRelationField
{
    public static function displayName(): string
    {
        return 'Ship Vias';
    }
    
    static function elementType(): string
    {
        return ShipVia::class;
    }

    /**
     * @inheritdoc
     */
    public static function icon(): string
    {
        return 'truck-arrow-right';
    }

    public static function defaultSelectionLabel(): string
    {
        return 'Add a Ship Via';
    }
}
