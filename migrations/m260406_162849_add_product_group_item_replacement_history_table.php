<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m260406_162849_add_product_group_item_replacement_history_table migration.
 */
class m260406_162849_add_product_group_item_replacement_history_table extends Migration
{
    const TABLE = "{{%mc_product_group_replacement}}";
    const PIVOT_TABLE = "{{%mc_product_group_replacement_items}}";

    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...

        $this->createTables();

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m260406_162849_add_product_group_item_replacement_history_table cannot be reverted.\n";
        return false;
    }

    private function createTables() {

        // create the history table
        if (!$this->db->tableExists(self::TABLE)) {
            $this->createTable(self::TABLE, [
                'id int NOT NULL AUTO_INCREMENT',
                // 'elementId' => $this->integer()->notNull(),
                'originalItemId' => $this->integer()->notNull(),
                'newItemId' => $this->integer()->notNull(),
                'itemsUpdated' => $this->integer(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
                'PRIMARY KEY(id)',
            ]);

            $this->addForeignKey(
                $this->db->getForeignKeyName(),
                self::TABLE,
                'originalItemId',
                '{{%elements}}',
                'id',
                'CASCADE',
                null
            );

            $this->addForeignKey(
                $this->db->getForeignKeyName(),
                self::TABLE,
                'newItemId',
                '{{%elements}}',
                'id',
                'CASCADE',
                null
            );
        }

        if (!$this->db->tableExists(self::PIVOT_TABLE)) {
            $this->createTable(self::PIVOT_TABLE, [
                'id int NOT NULL AUTO_INCREMENT',
                'replacementId' => $this->integer()->notNull(),
                'productGroupLineId' => $this->integer(),
                'originalUom' => $this->string()->notNull(),
                'newUom' => $this->string()->notNull(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'PRIMARY KEY(id)',
            ]);

            $this->addForeignKey(
                $this->db->getForeignKeyName(),
                self::PIVOT_TABLE,
                'replacementId',
                self::TABLE,
                'id',
                'CASCADE',
                null
            );

            $this->addForeignKey(
                $this->db->getForeignKeyName(),
                self::PIVOT_TABLE,
                'productGroupLineId',
                '{{%mc_product_group_lines}}',
                'id',
                'SET NULL',
                null
            );
        }


        // // give it a foreign key to the elements table
        // $this->addForeignKey(
        //     $this->db->getForeignKeyName(),
        //     self::TABLE,
        //     'elementId',
        //     '{{%elements}}',
        //     'id',
        //     'CASCADE',
        //     null
        // );
        
        echo "mc_product_groups table created.\n";

    }
}
