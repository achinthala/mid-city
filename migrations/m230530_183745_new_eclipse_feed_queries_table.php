<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m230530_183745_new_eclipse_feed_queries_table migration.
 */
class m230530_183745_new_eclipse_feed_queries_table extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {

        // Place migration code here...

        if (!$this->db->tableExists('{{%eclipse_feed_dates}}')) {
            // create the products table
            $this->createTable('{{%eclipse_feed_dates}}', [
                'id' => $this->primaryKey(),
                'name' => $this->string()->notNull(),
                'last' => $this->dateTime(),
            ]);
        }
        echo "eclipse_feed_dates table created.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230530_183745_new_eclipse_feed_queries_table cannot be reverted.\n";
        return false;
    }
}
