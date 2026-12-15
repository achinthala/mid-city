<?php

namespace modules\midcitycommerce\elements\db;

use craft\elements\db\ElementQuery;
use craft\helpers\Db;

class OrderStatusQuery extends ElementQuery
{
    const PAGE_SIZE_DEFAULT = 30;

    public $handle;
    public $letter;

    // ============================================== //
    // =============== Filter Methods =============== //
    // ============================================== //

    public function handle($value): self
    {
        $this->handle = $value;
        return $this;
    }

    public function letter($value): self
    {
        $this->letter = $value;
        return $this;
    }


    protected function beforePrepare(): bool
    {
        // join in the products table
        $this->joinElementTable('commerce_order_statuses');

        // select the price and currency columns
        $this->query->select([
            'commerce_order_statuses.handle',
            'commerce_order_statuses.letter',
        ]);

        if ($this->handle) {
            $this->subQuery->andWhere(Db::parseParam('commerce_order_statuses.handle', $this->handle));
        }
        if ($this->letter) {
            $this->subQuery->andWhere(Db::parseParam('commerce_order_statuses.letter', $this->letter));
        }


        return parent::beforePrepare();
    }
}
