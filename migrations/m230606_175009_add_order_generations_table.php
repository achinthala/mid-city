<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m230606_175009_add_order_generations_table migration.
 */
class m230606_175009_add_order_generations_table extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Build Generations Table
        $table = '{{%commerce_order_generations}}';

        if (!$this->db->tableExists($table)) {
            // create the products table
            $this->createTable($table, [
                'id int NOT NULL AUTO_INCREMENT',
                'eclipseOid' => $this->string()->notNull(),
                'generationId' => $this->integer()->notNull(),
                'billToId' => $this->integer()->notNull(),
                'shipBranch' => $this->integer()->defaultValue(1),
                'orderedBy' => $this->string(),
                'subtotal' => $this->float(2)->notNull()->defaultValue(0),
                'totalTax' => $this->float(2)->notNull()->defaultValue(0),
                'totalShipping' => $this->float(2)->notNull()->defaultValue(0),
                'discount' => $this->float(2)->notNull()->defaultValue(0),
                'total' => $this->float(2)->notNull()->defaultValue(0),
                'status' => $this->string(),
                'shipVia' => $this->string(),
                'writer' => $this->string(),
                'invoiceURL' => $this->string(),
                'poNumber' => $this->string(),
                'releaseNumber' => $this->string(),
                'salesperson' => $this->string(),
                'orderDate' => $this->dateTime()->notNull(),
                'shipDate' => $this->dateTime(),
                'requiredDate' => $this->dateTime(),
                'shipping_street1' => $this->string(),
                'shipping_street2' => $this->string(),
                'shipping_city' => $this->string(),
                'shipping_state' => $this->string(),
                'shipping_zip' => $this->string(),
                'shipping_country' => $this->string(),
                'shippingInstructions' => $this->text(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'PRIMARY KEY(id)',
            ]);

            echo "commerce_order_generations table created.\n";

            // creates index for column `eclipseOid`
            $this->createIndex(
                'order_generations_eclipseOid',
                '{{%commerce_order_generations}}',
                'eclipseOid'
            );
            $this->createIndex(
                'orders_eclipseOid',
                '{{%commerce_orders}}',
                'eclipseOid',
                true
            );

            // creates index for column `billToId`
            $this->createIndex(
                'order_generations_customer_account',
                '{{%commerce_order_generations}}',
                'billToId'
            );

            echo "commerce_order_generations has been indexed.\n";

            // give it a foreign key to the orders table
            $this->addForeignKey(
                $this->db->getForeignKeyName(),
                '{{%commerce_order_generations}}',
                'eclipseOid',
                '{{%commerce_orders}}',
                'eclipseOid',
                'CASCADE',
                null
            );

            echo "commerce_order_generations foreign key to commerce_orders created.\n";
        }

        // remove columns from orders (move to another migration)

        // change order user ID to customer account ID ?
        

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230606_175009_add_order_generations_table cannot be reverted.\n";
        return false;
    }
}
