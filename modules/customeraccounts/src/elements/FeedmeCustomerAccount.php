<?php

namespace modules\customeraccounts\elements;

use Cake\Utility\Hash;
use Craft;
use craft\base\Element as BaseElement;
use craft\feedme\base\Element;
use craft\feedme\base\ElementInterface as FeedmeElementInterface;
use craft\feedme\models\ElementGroup;
use craft\base\ElementInterface;
use modules\customeraccounts\elements\CustomerAccount;


class FeedmeCustomerAccount extends Element implements FeedmeElementInterface
{
    // Properties
    // =========================================================================

    public static $name = 'Customer Account';
    public static $class = CustomerAccount::class;

    public $element;


    // Templates
    // =========================================================================

    public function getGroupsTemplate(): string
    {
        return 'customeraccounts/_feedme/elements/customeraccounts/groups';
    }

    public function getColumnTemplate(): string
    {
        return 'customeraccounts/_feedme/elements/customeraccounts/column';
    }

    public function getMappingTemplate(): string
    {
        //return 'feed-me/_includes/elements/entry/map';
        return 'customeraccounts/_feedme/elements/customeraccounts/map';
    }


    // Public Methods
    // =========================================================================

    public function getGroups(): array
    {
        return [];
    }

    public function getQuery($settings, $params = []): mixed
    {
        $query = CustomerAccount::find();

        $criteria = $params;

        $siteId = Hash::get($settings, 'siteId');

        if ($siteId) {
            $criteria['siteId'] = $siteId;
        }

        Craft::configure($query, $criteria);

        return $query;
    }

    public function setModel($settings): CustomerAccount
    {
        $this->element = new CustomerAccount();


        $siteId = Hash::get($settings, 'siteId');

        if ($siteId) {
            $this->element->siteId = $siteId;
        }

        return $this->element;
    }

    public function save($element, $settings): bool
    {
        $this->element = $element;

        // $propagate = !(isset($settings['siteId']) && $settings['siteId']);

        // $this->element->setScenario(BaseElement::SCENARIO_ESSENTIALS);

        if (!Craft::$app->elements->saveElement($element, true, true, Hash::get($this->feed, 'updateSearchIndexes'))) {
            return false;
        }

        // // We have to turn off validation - otherwise Spam checks will kick in
        // if (!Craft::$app->getElements()->saveElement($this->element, false, $propagate)) {
        //     return false;
        // }

        return true;
    }
}