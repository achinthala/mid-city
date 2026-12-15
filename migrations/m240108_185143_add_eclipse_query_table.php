<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m240108_185143_add_eclipse_query_table migration.
 */
class m240108_185143_add_eclipse_query_table extends Migration
{
    const TABLE = "{{%eclipse_queries}}";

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
        echo "m240108_185143_add_eclipse_query_table cannot be reverted.\n";
        return false;
    }


    private function createTables() {

        // create the products table
        $this->createTable(self::TABLE, [
            'uid' => $this->string(36)->notNull(),
            'response' => $this->text(),
            'PRIMARY KEY(uid)',
        ]);
        
        echo "mc_product_groups table created.\n";

    }
}
