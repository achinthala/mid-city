<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m231005_172929_add_balance_due_to_generations migration.
 */
class m231005_172929_add_balance_due_to_generations extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $genTable = '{{%commerce_order_generations}}';

        $this->dropColumn($genTable, 'paymentAmount');
        $this->addColumn($genTable, 'balanceDue', $this->float(2)->after('paymentDate'));

        echo "payment date column added to order generations table.\n";

        return true;
    }
    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m231005_172929_add_balance_due_to_generations cannot be reverted.\n";
        return false;
    }
}
