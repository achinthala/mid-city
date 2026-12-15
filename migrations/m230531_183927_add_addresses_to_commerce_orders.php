<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;
use modules\midcitycommerce\db\Table;

/**
 * m230531_183927_add_addresses_to_commerce_orders migration.
 */
class m230531_183927_add_addresses_to_commerce_orders extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $table = '{{%commerce_orders}}';
        $this->addColumn($table, 'street2', $this->string()->after('street1'));
        $this->addColumn($table, 'billing_street1', $this->string()->after('country'));
        $this->addColumn($table, 'billing_street2', $this->string()->after('billing_street1'));
        $this->addColumn($table, 'billing_city', $this->string()->after('billing_street2'));
        $this->addColumn($table, 'billing_state', $this->string()->after('billing_city'));
        $this->addColumn($table, 'billing_zip', $this->string()->after('billing_state'));
        $this->addColumn($table, 'billing_country', $this->string()->after('billing_zip'));

        echo "commerce_orders table updated.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230531_183927_add_addresses_to_commerce_orders cannot be reverted.\n";
        return false;
    }
}
