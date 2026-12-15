<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m250606_172044_create_buy_lines_table migration.
 */
class m250606_172044_create_buy_lines_table extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $table = '{{%mc_buy_line_groups}}';

        if (!$this->db->tableExists($table)) {
            // create the products table
            $this->createTable($table, [
                'id int NOT NULL AUTO_INCREMENT',
                'description' => $this->string(),
                'buyLineIds' => $this->longText(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'PRIMARY KEY(id)',
            ]);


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
        echo "mc_buy_line_groups table created.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m250606_172044_create_buy_lines_table cannot be reverted.\n";
        return false;
    }
}
