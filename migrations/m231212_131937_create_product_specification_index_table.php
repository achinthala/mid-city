<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m231212_131937_create_product_specification_index_table migration.
 */
class m231212_131937_create_product_specification_index_table extends Migration
{
    const TABLE = "{{%mc_product_specification_index}}";

    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...

        if (!$this->db->tableExists(self::TABLE)) {
            $this->createTables();
            $this->indexTables();
            $this->createForeignKeys();
        }

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m231212_131937_create_product_specification_index_table cannot be reverted.\n";
        return false;
    }


    private function createTables() {

        // create the products table
        $this->createTable(self::TABLE, [
            'elementId' => $this->integer()->notNull(),
            'attribute' => $this->string()->notNull(),
            'value' => $this->string(512)->notNull(),
            'PRIMARY KEY(elementId, attribute)',
        ]);
        
        echo "mc_product_groups table created.\n";

    }

    private function indexTables() {

        $this->createIndex(
            $this->db->getIndexName(self::TABLE, 'value'),
            self::TABLE,
            'value',
        );

        echo "mc_product_specification_index has been indexed.\n";

    }

    private function createForeignKeys() {

        // give it a foreign key to the elements table
        $this->addForeignKey(
            $this->db->getForeignKeyName(),
            self::TABLE,
            'elementId',
            '{{%elements}}',
            'id',
            'CASCADE',
            'CASCADE',
        );
        echo "foreign keys set up for mc_product_specification_index.\n";
    }
}
