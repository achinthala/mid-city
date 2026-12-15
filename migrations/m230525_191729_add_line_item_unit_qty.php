<?php

namespace craft\contentmigrations;

use craft\db\Migration;

/**
 * m230525_191729_add_line_item_unit_qty migration.
 */
class m230525_191729_add_line_item_unit_qty extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        $table = "{{%commerce_lineitems}}";

        // update the products table
        if ($this->db->tableExists($table)) {
            $this->addColumn($table, 'unitQty', $this->float()->defaultValue(1)->after('unit'));

            echo "commerce_orders table updated.\n";

            return true;
        }

        
        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230525_191729_add_line_item_unit_qty cannot be reverted.\n";
        return false;
    }
}
