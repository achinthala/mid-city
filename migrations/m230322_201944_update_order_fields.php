<?php

namespace craft\contentmigrations;

use craft\db\Migration;

/**
 * m230322_201944_update_order_fields migration.
 */
class m230322_201944_update_order_fields extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        $table = '{{%commerce_orders}}';

        // update the orders table

        if (!$this->db->tableExists($table)) {
            // create the orders table
            $this->createTable($table, [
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
                $table,
                'id',
                '{{%elements}}',
                'id',
                'CASCADE',
                null
            );

            // give it a foreign key to the users table
            $this->addForeignKey(
                $this->db->getForeignKeyName(),
                $table,
                'userId',
                '{{%users}}',
                'id',
                'CASCADE',
                null
            );
        }
        echo "commerce_orders table created.\n";


        $this->addColumn($table, 'priceBranch', $this->integer()->notNull()->after('customerNumber'));
        $this->addColumn($table, 'shipBranch', $this->integer()->notNull()->after('priceBranch'));
        $this->addColumn($table, 'billToCustomer', $this->integer()->after('shipBranch'));
        $this->addColumn($table, 'shipToCustomer', $this->integer()->after('billToCustomer'));
        $this->addColumn($table, 'orderStatus', $this->string()->after('shipToCustomer'));
        $this->addColumn($table, 'shipDate', $this->dateTime()->after('orderStatus'));
        $this->addColumn($table, 'requiredDate', $this->dateTime()->after('shipDate'));
        $this->addColumn($table, 'phone', $this->string()->after('shipVia'));
        $this->addColumn($table, 'email', $this->string()->after('phone'));
        $this->addColumn($table, 'street1', $this->string()->after('email'));
        $this->addColumn($table, 'city', $this->string()->after('street1'));
        $this->addColumn($table, 'state', $this->string()->after('city'));
        $this->addColumn($table, 'zip', $this->string()->after('state'));
        $this->addColumn($table, 'country', $this->string()->after('zip'));

        //=== REMOVED: ===//
        $this->dropColumn( $table, 'shippingAddress' );
        $this->dropColumn( $table, 'status' );
        $this->renameColumn( $table, 'customerNumber', 'customerPONumber' );
        $this->renameColumn( $table, 'note', 'shippingInstructions' );
        $this->alterColumn($table, 'shippingInstructions', $this->text() );


        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230322_201944_update_order_fields cannot be reverted.\n";
        return false;
    }
}
