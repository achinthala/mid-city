<?php
namespace modules\customeraccounts\elements\db;

use craft\db\Query;
use craft\elements\db\ElementQuery;
use craft\helpers\Db;

class CustomerAccountQuery extends ElementQuery
{
    // public $title;
    public $eclipse_id;
    public $is_web_shipto;


    // public function title($value): self
    // {
    //     $this->title = $value;
    //     return $this;
    // }

    public function eclipseId($value): self
    {
        $this->eclipse_id = $value;
        return $this;
    }

    public function isWebShipTo(bool $value = true): self
    {
        $this->is_web_shipto = $value;
        return $this;
    }

    protected function beforePrepare(): bool
    {
        // join in the products table
        $this->joinElementTable('customer_accounts');

        // select the price and currency columns
        $this->query->select([
            'customer_accounts.eclipse_id',
        ]);

        if ($this->eclipse_id) {
            if (is_array($this->eclipse_id)) {
                $this->subQuery->andWhere(Db::parseParam('customer_accounts.eclipse_id', $this->eclipse_id, 'IN'));
            } else {
                $this->subQuery->andWhere(Db::parseParam('customer_accounts.eclipse_id', $this->eclipse_id));
            }
        }

        if ($this->is_web_shipto) {
            $this->isShipTo(true)->isConsignment(false);
        }

        return parent::beforePrepare();
    }
}