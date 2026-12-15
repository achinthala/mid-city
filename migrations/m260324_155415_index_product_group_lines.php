<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m260324_155415_index_product_group_lines migration.
 */
class m260324_155415_index_product_group_lines extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $this->createIndex(
            'product_group_lines_itemId_index',
            '{{%mc_product_group_lines}}',
            'itemId'
        );
        $this->createIndex(
            'product_group_lines_productId_index',
            '{{%mc_product_group_lines}}',
            'productId'
        );

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m260324_155415_index_product_group_lines cannot be reverted.\n";
        return false;
    }
}
