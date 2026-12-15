<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m230719_132610_add_fields_to_orders migration.
 */
class m230719_132610_add_fields_to_orders extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $ordersTable = '{{%commerce_orders}}';

        $this->addColumn($ordersTable, 'orderedBy', $this->string()->after('userId'));

        echo "commerce_orders table updated.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230719_132610_add_fields_to_orders cannot be reverted.\n";
        return false;
    }
}
