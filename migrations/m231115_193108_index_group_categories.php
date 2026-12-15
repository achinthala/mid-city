<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m231115_193108_index_group_categories migration.
 */
class m231115_193108_index_group_categories extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $groupsTable = "{{%mc_product_groups}}";

        if (!$this->db->tableExists($groupsTable)) return false;

        $this->createIndex(
            'mc_groups_category_index',
            $groupsTable,
            'category'
        );
        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m231115_193108_index_group_categories cannot be reverted.\n";
        return false;
    }
}
