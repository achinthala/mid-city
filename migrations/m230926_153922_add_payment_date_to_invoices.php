<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m230926_153922_add_payment_date_to_invoices migration.
 */
class m230926_153922_add_payment_date_to_invoices extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $genTable = '{{%commerce_order_generations}}';

        $this->addColumn($genTable, 'paymentDate', $this->dateTime()->after('invoiceDueDate'));
        $this->addColumn($genTable, 'paymentAmount', $this->float(2)->after('paymentDate'));

        echo "payment date column added to order generations table.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230926_153922_add_payment_date_to_invoices cannot be reverted.\n";
        return false;
    }
}
