<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;
use modules\midcitycommerce\db\Table;

/**
 * m230802_202536_add_isOpen_to_lineitems migration.
 */
class m230802_202536_add_isOpen_to_lineitems extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $lineItemsTable = '{{%commerce_lineitems}}';

        $this->addColumn($lineItemsTable, 'isOpen', $this->boolean()->after('total')->defaultValue(false));

        echo "isOpen added to commerce_lineitems table.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230802_202536_add_isOpen_to_lineitems cannot be reverted.\n";
        return false;
    }
}
