<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m230719_193454_add_order_comments migration.
 */
class m230719_193454_add_order_comments extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $ordersTable = '{{%commerce_orders}}';

        $this->addColumn($ordersTable, 'comments', $this->text()->after('billing_country'));

        echo "commerce_orders table updated.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230719_193454_add_order_comments cannot be reverted.\n";
        return false;
    }
}
