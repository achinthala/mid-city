<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m230707_200315_index_customer_account_id migration.
 */
class m230707_200315_index_customer_account_id extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...

        $this->createIndex(
            'eclipse_id_unique',
            '{{%customer_accounts}}',
            'eclipse_id',
        );
        echo "customer_account eclipse_id index created.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230707_200315_index_customer_account_id cannot be reverted.\n";
        return false;
    }
}
