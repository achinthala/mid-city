<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;
use modules\midcitycommerce\db\Table;

/**
 * m230623_134659_remove_invoice_url_from_orders migration.
 */
class m230623_134659_remove_invoice_url_from_orders extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $this->dropColumn('{{%commerce_orders}}', 'invoiceURL');

        echo "invoiceURL column dropped from commerce_orders table";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230623_134659_remove_invoice_url_from_orders cannot be reverted.\n";
        return false;
    }
}
