<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m250107_212348_index_order_status migration.
 */
class m250107_212348_index_order_status extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        $generationsTable = '{{%commerce_order_generations}}';

        // Place migration code here...
        if (!$this->db->tableExists($generationsTable)) return false;

        $this->createIndex(
            'order_generations_status',
            $generationsTable,
            'status'
        );

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m250107_212348_index_order_status cannot be reverted.\n";
        return false;
    }
}
