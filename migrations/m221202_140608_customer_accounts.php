<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m221202_140608_customer_accounts migration.
 */
class m221202_140608_customer_accounts extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...

        if (!$this->db->tableExists('{{%customer_accounts}}')) {
            // create the products table
            $this->createTable('{{%customer_accounts}}', [
                'id' => $this->integer()->notNull(),
                'eclipse_id' => $this->integer()->notNull(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
                'PRIMARY KEY(id)',
            ]);
        
            // give it a foreign key to the elements table
            $this->addForeignKey(
                $this->db->getForeignKeyName(),
                '{{%customer_accounts}}',
                'id',
                '{{%elements}}',
                'id',
                'CASCADE',
                null
            );
        }
        echo "customer_accounts table created.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m221202_140608_customer_accounts cannot be reverted.\n";
        return false;
    }
}
