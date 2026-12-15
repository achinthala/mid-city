<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m230601_204752_update_order_status_indexes migration.
 */
class m230601_204752_update_order_status_indexes extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {

        // Place migration code here...
        $table = '{{%commerce_order_statuses}}';

        $this->dropIndex('order_status_handle', $table);
        $this->dropIndex('order_status_new_handle', $table);

        // creates index for column `letter`
        $this->createIndex(
            'order_status_letter',
            $table,
            'letter'
        );
        // creates index for column `handle`
        $this->createIndex(
            'order_status_handle',
            $table,
            'handle'
        );
        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230601_204752_update_order_status_indexes cannot be reverted.\n";
        return false;
    }
}
