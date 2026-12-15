<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m240520_125112_support_line_items_with_no_registered_product migration.
 */
class m240520_125112_support_line_items_with_no_registered_product extends Migration
{
    const LINE_ITEMS_TABLE = "{{%commerce_lineitems}}";

    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...

        // remove notNull attribute
        $this->alterColumn(self::LINE_ITEMS_TABLE, 'itemId', $this->integer() );
        echo "itemId column successfully updated to allow NULL.\n";

        $this->createForeinKeys();

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m240520_125112_support_line_items_with_no_registered_product cannot be reverted.\n";
        return false;
    }

    private function createForeinKeys(): void {

        // give it a foreign key to the elements table
        $this->addForeignKey(
            $this->db->getForeignKeyName(),
            self::LINE_ITEMS_TABLE,
            'itemId',
            '{{%elements}}',
            'id',
            'SET NULL',
            'CASCADE',
        );
        echo "foreign key set up for itemId on Line Items table.\n";

    }
}
