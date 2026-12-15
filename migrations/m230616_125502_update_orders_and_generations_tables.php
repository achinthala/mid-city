<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m230616_125502_update_orders_and_generations_tables migration.
 */
class m230616_125502_update_orders_and_generations_tables extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $generationsTable = '{{%commerce_order_generations}}';
        $lineItemsTable = '{{%commerce_lineitems}}';
        $ordersTable = '{{%commerce_orders}}';

        // ========= update generations table ========= //
        $this->addColumn($generationsTable, 'shipToId', $this->integer()->after('billToId'));
        $this->addColumn($generationsTable, 'shipToName', $this->string()->after('shipToId'));
        $this->addColumn($generationsTable, 'phoneNumber', $this->string()->after('shipVia'));
        $this->addColumn($generationsTable, 'emailAddress', $this->string()->after('phoneNumber'));

        // ========= update line items table ========= //
        $this->addColumn($lineItemsTable, 'lineId', $this->integer()->after('generationId')->defaultValue(1));
        
        // ========= remove from orders table ========= //
        $this->dropColumn($ordersTable, 'priceBranch');
        $this->dropColumn($ordersTable, 'shipBranch');
        $this->dropColumn($ordersTable, 'billToCustomer');
        $this->dropColumn($ordersTable, 'shipToCustomer');
        $this->dropColumn($ordersTable, 'orderStatus');
        $this->dropColumn($ordersTable, 'shipDate');
        $this->dropColumn($ordersTable, 'requiredDate');

        $this->dropColumn($ordersTable, 'street1');
        $this->dropColumn($ordersTable, 'street2');
        $this->dropColumn($ordersTable, 'city');
        $this->dropColumn($ordersTable, 'state');
        $this->dropColumn($ordersTable, 'zip');
        $this->dropColumn($ordersTable, 'country');
        $this->dropColumn($ordersTable, 'shippingInstructions');

        $this->addColumn($ordersTable, 'orderDate', $this->dateTime()->after('invoiceURL'));

        $this->dropForeignKey('fk_ohpwqooznegqtjjjrvlmhkmcmcszzmvastkk', $ordersTable);

        // give it a foreign key to the users table
        $this->addForeignKey(
            $this->db->getForeignKeyName(),
            $ordersTable,
            'userId',
            '{{%users}}',
            'id',
            'SET NULL',
            'CASCADE'
        );



        // ========= CREATE INDECES ========= //

        // index content productId field?

        // generations
        $this->createIndex(
            'generations_order_date',
            $generationsTable,
            'orderDate'
        );

        $this->createIndex(
            'orders_submitted_at_date',
            $ordersTable,
            'orderDate',
        );

        
        // line items
         $this->createIndex(
            'line_item_item_id',
            $lineItemsTable,
            'itemId'
        );

        $this->createIndex(
           'line_item_eclipse_oid_and_generation_id',
           $lineItemsTable,
           ['eclipseOid', 'generationId']
       );


        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230616_125502_update_orders_and_generations_tables cannot be reverted.\n";
        return false;
    }
}
