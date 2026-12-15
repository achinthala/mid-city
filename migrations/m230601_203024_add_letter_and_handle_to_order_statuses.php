<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m230601_203024_add_letter_and_handle_to_order_statuses migration.
 */
class m230601_203024_add_letter_and_handle_to_order_statuses extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $table = '{{%commerce_order_statuses}}';
        $this->renameColumn($table, 'handle', 'letter');
        $this->addColumn($table, 'handle', $this->string()->after('id'));


        // creates index for column `handle`
        $this->createIndex(
            'order_status_new_handle',
            '{{%commerce_order_statuses}}',
            'handle'
        );


        echo "commerce_order_statuses table updated.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230601_203024_add_letter_and_handle_to_order_statuses cannot be reverted.\n";
        return false;
    }
}
