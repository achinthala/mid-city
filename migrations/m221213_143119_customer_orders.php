<?php

namespace craft\contentmigrations;

use craft\db\Migration;

/**
 * m221213_143119_customer_orders migration.
 */
class m221213_143119_customer_orders extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...

        $ordersTable = "{{%commerce_orders}}";
        $lineItemsTable = "{{%commerce_lineitems}}";

        if (!$this->db->tableExists($ordersTable)) {
            // create the products table
            $this->createTable($ordersTable, [
                'id' => $this->integer()->notNull(),
                'userId' => $this->integer(),
                'customerNumber' => $this->integer(),
                // 'number' => $this->string()->notNull(),
                // 'reference' => $this->string(),
                'shippingAddress' => $this->string(),
                'subtotal' => $this->float(2)->notNull()->defaultValue(0),
                'totalTax' => $this->float(2)->notNull()->defaultValue(0),
                'totalShipping' => $this->float(2)->notNull()->defaultValue(0),
                'total' => $this->float(2)->notNull()->defaultValue(0),
                'status' => $this->string(),
                'shipVia' => $this->string(),
                'invoiceURL' => $this->string(),
                'note' => $this->string(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
                'PRIMARY KEY(id)',
            ]);

            // give it a foreign key to the elements table
            $this->addForeignKey(
                $this->db->getForeignKeyName(),
                $ordersTable,
                'id',
                '{{%elements}}',
                'id',
                'CASCADE',
                null
            );

            // give it a foreign key to the users table
            $this->addForeignKey(
                $this->db->getForeignKeyName(),
                $ordersTable,
                'userId',
                '{{%users}}',
                'id',
                'CASCADE',
                null
            );
        }
        echo "commerce_orders table created.\n";


        if (!$this->db->tableExists($lineItemsTable)) {
            // create the products table
            $this->createTable($lineItemsTable, [
                'id int NOT NULL AUTO_INCREMENT',
                'orderId' => $this->integer()->notNull(),
                'itemId' => $this->integer()->notNull(),
                'productId' => $this->integer()->notNull(),
                'modelNumber' => $this->string(),
                'description' => $this->string()->notNull(),
                'unit' => $this->string()->notNull()->defaultValue('ea'),
                'price' => $this->float(2)->notNull(),
                'qty' => $this->integer()->notNull()->defaultValue(1),
                'total' => $this->float(2)->notNull(),
                'note' => $this->string(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'PRIMARY KEY(id)',
            ]);

            // give it a foreign key to the orders table
            $this->addForeignKey(
                $this->db->getForeignKeyName(),
                $lineItemsTable,
                'orderId',
                $ordersTable,
                'id',
                'CASCADE',
                null
            );
        }
        echo "commerce_lineitems table created.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m221213_143119_customer_orders cannot be reverted.\n";
        return false;
    }
}
