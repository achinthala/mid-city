<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m230720_155000_index_line_item_product_id migration.
 */
class m230720_155000_index_line_item_product_id extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {

        $lineItemsTable = '{{%commerce_lineitems}}';

        $this->createIndex(
            'line_items_product_id',
            $lineItemsTable,
            'productId'
        );
        echo "generation id index added to commerce_order_generations table.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230720_155000_index_line_item_product_id cannot be reverted.\n";
        return false;
    }
}
