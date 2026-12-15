<?php

namespace modules\midcitycommerce\elements;

use Cake\Utility\Hash;
use Craft;
use craft\feedme\base\Element;
use craft\feedme\base\ElementInterface as FeedmeElementInterface;
use modules\midcitycommerce\elements\Order;

class FeedmeOrder extends Element implements FeedmeElementInterface
{
    // Properties
    // =========================================================================

    public static $name = 'Order';
    public static $class = Order::class;

    public $element;


    // Templates
    // =========================================================================

    public function getGroupsTemplate(): string
    {
        return 'commerce/_feedme/elements/orders/groups';
    }

    public function getColumnTemplate(): string
    {
        return 'commerce/_feedme/elements/orders/column';
    }

    public function getMappingTemplate(): string
    {
        //return 'feed-me/_includes/elements/entry/map';
        return 'commerce/_feedme/elements/orders/map';
    }


    // Public Methods
    // =========================================================================

    public function getGroups(): array
    {
        return [];
    }

    public function getQuery($settings, $params = []): mixed
    {
        $query = Order::find();

        $criteria = $params;

        $siteId = Hash::get($settings, 'siteId');

        if ($siteId) {
            $criteria['siteId'] = $siteId;
        }

        Craft::configure($query, $criteria);

        return $query;
    }

    public function setModel($settings): Order
    {
        $this->element = new Order();


        $siteId = Hash::get($settings, 'siteId');

        if ($siteId) {
            $this->element->siteId = $siteId;
        }

        return $this->element;
    }

    public function save($element, $settings): bool
    {
        $this->element = $element;

        if (!Craft::$app->elements->saveElement($element, true, true, Hash::get($this->feed, 'updateSearchIndexes'))) {
            return false;
        }

        return true;
    }
}