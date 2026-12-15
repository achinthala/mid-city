<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;
use modules\midcitycommerce\db\Table;

/**
 * m230619_154502_expand_order_fields migration.
 */
class m230619_154502_expand_order_fields extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $this->addColumn('{{%commerce_orders}}', 'billToId', $this->integer()->after('userId'));

        echo 'billToId added to commerce_orders table';

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230619_154502_expand_order_fields cannot be reverted.\n";
        return false;
    }
}
