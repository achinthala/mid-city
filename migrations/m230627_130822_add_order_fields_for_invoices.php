<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m230627_130822_add_order_fields_for_invoices migration.
 */
class m230627_130822_add_order_fields_for_invoices extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $genTable = '{{%commerce_order_generations}}';
        $linesTable = '{{%commerce_lineitems}}';

        // Line Items
        $this->addColumn($linesTable, 'qtyShipped', $this->integer()->after('qty')->notNull()->defaultValue(0));

        // Generations
        $this->dropColumn($genTable, 'invoiceURL');

        $this->addColumn($genTable, 'invoiceNumber', $this->integer()->after('generationId'));
        $this->addColumn($genTable, 'invoiceDate', $this->dateTime()->after('orderDate'));
        $this->addColumn($genTable, 'termsCode', $this->string()->after('salesperson'));


        $this->createIndex(
            'generation_invoice_number_index',
            $genTable,
            'invoiceNumber'
        );

        $this->createIndex(
            'generation_invoice_number_and_oid_index',
            $genTable,
            ['eclipseOid', 'invoiceNumber']
        );

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230627_130822_add_order_fields_for_invoices cannot be reverted.\n";
        return false;
    }
}
