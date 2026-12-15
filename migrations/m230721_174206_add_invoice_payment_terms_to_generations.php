<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m230721_174206_add_invoice_payment_terms_to_generations migration.
 */
class m230721_174206_add_invoice_payment_terms_to_generations extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $genTable = '{{%commerce_order_generations}}';

        $this->addColumn($genTable, 'invoiceDueDate', $this->dateTime()->after('invoiceDate'));
        $this->addColumn($genTable, 'discountDate', $this->dateTime()->after('discount'));

        echo "due date columns added to order generations table.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230721_174206_add_invoice_payment_terms_to_generations cannot be reverted.\n";
        return false;
    }
}
