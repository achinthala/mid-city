<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m231113_165700_create_product_group_tables migration.
 */
class m231113_165700_create_product_group_tables extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $groupsTable = "{{%mc_product_groups}}";
        $linesTable = "{{%mc_product_group_lines}}";

        if (!$this->db->tableExists($groupsTable)) {
            // create the products table
            $this->createTable($groupsTable, [
                'id int NOT NULL AUTO_INCREMENT',
                'name' => $this->string()->notNull(),
                'category' => $this->string(),
                'accountId' => $this->integer()->notNull(),
                'ownerId' => $this->integer(),
                'private' => $this->boolean()->defaultValue(false),
                'description' => $this->string(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'PRIMARY KEY(id)',
            ]);

            $this->createIndex(
                'mc_pg_account',
                $groupsTable,
                'accountId'
            );

            echo "mc_product_groups has been indexed.\n";


            // give it a foreign key to the elements table
            $this->addForeignKey(
                $this->db->getForeignKeyName(),
                $groupsTable,
                'id',
                '{{%elements}}',
                'id',
                'CASCADE',
                null
            );

            // give it a foreign key to the customer accounts table
            $this->addForeignKey(
                $this->db->getForeignKeyName(),
                $groupsTable,
                'accountId',
                '{{%customer_accounts}}',
                'eclipse_id',
                'CASCADE',
            );

            // give it a foreign key for the owner ID
            $this->addForeignKey(
                $this->db->getForeignKeyName(),
                $groupsTable,
                'ownerId',
                '{{%users}}',
                'id',
                'SET NULL',
            );
        }
        echo "mc_product_groups table created.\n";


        if (!$this->db->tableExists($linesTable)) {
            // create the products table
            $this->createTable($linesTable, [
                'id int NOT NULL AUTO_INCREMENT',
                'groupId' => $this->integer()->notNull(),
                'itemId' => $this->integer()->notNull(),
                'productId' => $this->integer()->notNull(),
                'qty' => $this->integer()->notNull()->defaultValue(1),
                'unit' => $this->string()->notNull()->defaultValue('ea'),
                'PRIMARY KEY(id)',
            ]);

            $this->createIndex(
                'mc_pg_lines_groups',
                $linesTable,
                'groupId'
            );

            // give it a foreign key to the product groups table
            $this->addForeignKey(
                $this->db->getForeignKeyName(),
                $linesTable,
                'groupId',
                $groupsTable,
                'id',
                'CASCADE'
            );
        }
        echo "mc_product_group_lines table created.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m231113_165700_create_product_group_tables cannot be reverted.\n";
        return false;
    }
}
