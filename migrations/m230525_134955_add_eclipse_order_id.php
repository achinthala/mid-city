<?php

namespace craft\contentmigrations;

use craft\db\Migration;

/**
 * m230525_134955_add_eclipse_order_id migration.
 */
class m230525_134955_add_eclipse_order_id extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        $table = '{{%commerce_orders}}';

        // update the products table
        if ($this->db->tableExists($table)) {
            $this->addColumn($table, 'eclipseOid', $this->string()->after('id'));

            echo "commerce_orders table updated.\n";

            return true;
        }

        echo "commerce_orders table does not exist.\n";

        return false;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230525_134955_add_eclipse_order_id cannot be reverted.\n";
        return false;
    }
}
