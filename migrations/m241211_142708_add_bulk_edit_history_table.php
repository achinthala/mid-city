<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m241211_142708_add_bulk_edit_history_table migration.
 */
class m241211_142708_add_bulk_edit_history_table extends Migration
{
    const TABLE = "{{%mc_bulk_edits}}";

    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...

        if (!$this->db->tableExists(self::TABLE)) {
            $this->createTables();
        }

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m241211_142708_add_bulk_edit_history_table cannot be reverted.\n";
        return false;
    }

    private function createTables() {

        // create the products table
        $this->createTable(self::TABLE, [
            'id int NOT NULL AUTO_INCREMENT',
            // 'elementId' => $this->integer()->notNull(),
            'notice' => $this->text(),
            'permissionTags' => $this->string(),
            'mcInput' => $this->text(),
            'mcSkipped' => $this->text(),
            'itemsUpdated' => $this->text(),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
            'PRIMARY KEY(id)',
        ]);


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
