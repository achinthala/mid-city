<?php

namespace craft\contentmigrations;

use craft\db\Migration;
use modules\midcitycommerce\db\Table;

/**
 * Add serial number storage on commerce line items.
 *
 * Serials are populated by Feed Me order sync (feed #6).
 */
class m260529_120000_add_serial_numbers_to_lineitems extends Migration
{
    public function safeUp(): bool
    {
        $lineItemsTable = Table::LINEITEMS;

        if (!$this->db->columnExists($lineItemsTable, 'serialNumbers')) {
            $this->addColumn(
                $lineItemsTable,
                'serialNumbers',
                $this->json()->null()->after('isOpen')
            );
        }

        echo "serialNumbers column added to commerce_lineitems.\n";

        return true;
    }

    public function safeDown(): bool
    {
        $lineItemsTable = Table::LINEITEMS;

        if ($this->db->columnExists($lineItemsTable, 'serialNumbers')) {
            $this->dropColumn($lineItemsTable, 'serialNumbers');
        }

        return true;
    }
}
