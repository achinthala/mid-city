<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m230601_173226_create_order_statuses_table migration.
 */
class m230601_173226_create_order_statuses_table extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $table = '{{%commerce_order_statuses}}';

        if (!$this->db->tableExists($table)) {
            // create the products table
            $this->createTable($table, [
                'id' => $this->integer()->notNull(),
                'handle' => $this->string()->notNull(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
                'PRIMARY KEY(id)',
            ]);

            // creates index for column `handle`
            $this->createIndex(
                'order_status_handle',
                '{{%commerce_order_statuses}}',
                'handle'
            );

            // give it a foreign key to the elements table
            $this->addForeignKey(
                $this->db->getForeignKeyName(),
                $table,
                'id',
                '{{%elements}}',
                'id',
                'CASCADE',
                null
            );
        }

        echo "commerce_order_statuses table created.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230601_173226_create_order_statuses_table cannot be reverted.\n";
        return false;
    }
}
