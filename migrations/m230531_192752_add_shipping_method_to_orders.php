<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m230531_192752_add_shipping_method_to_orders migration.
 */
class m230531_192752_add_shipping_method_to_orders extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $table = '{{%commerce_orders}}';
        $this->addColumn($table, 'shippingMethod', $this->string()->after('total'));

        echo "commerce_orders table updated.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230531_192752_add_shipping_method_to_orders cannot be reverted.\n";
        return false;
    }
}
