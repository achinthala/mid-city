<?php

namespace modules\midcitycommerce\elements\db;

use craft\elements\db\ElementQuery;
use craft\helpers\Db;
use modules\midcitycommerce\db\Table;

class BuyLineGroupQuery extends ElementQuery
{
    const PAGE_SIZE_DEFAULT = 30;

    // public $description;
    // public $buyLineIds;

    // ============================================== //
    // =============== Filter Methods =============== //
    // ============================================== //

    // public function description($value): self
    // {
    //     $this->description = $value;
    //     return $this;
    // }

    // public function buyLineIds($value): self
    // {
    //     $this->buyLineIds = $value;
    //     return $this;
    // }


    protected function beforePrepare(): bool
    {
        // join in the products table
        $this->joinElementTable(Table::BUY_LINE_GROUPS);

        // select the price and currency columns
        $this->query->select([
            Table::BUY_LINE_GROUPS . '.id',
            Table::BUY_LINE_GROUPS . '.description',
            Table::BUY_LINE_GROUPS . '.buyLineIds',
            Table::BUY_LINE_GROUPS . '.dateCreated',
            Table::BUY_LINE_GROUPS . '.dateUpdated',
        ]);

        // if ($this->description) {
        //     $this->subQuery->andWhere(Db::parseParam('commerce_order_statuses.description', $this->description));
        // }
        // if ($this->buyLineIds) {
        //     $this->subQuery->andWhere(Db::parseParam('commerce_order_statuses.buyLineIds', $this->buyLineIds));
        // }


        return parent::beforePrepare();
    }
}
