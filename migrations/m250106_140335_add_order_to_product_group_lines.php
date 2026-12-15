<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;
use modules\customeraccounts\elements\ProductGroup;

/**
 * m250106_140335_add_order_to_product_group_lines migration.
 */
class m250106_140335_add_order_to_product_group_lines extends Migration
{
    const PRODUCT_GROUP_LINES_TABLE = "{{%mc_product_group_lines}}";


    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $this->addColumn(self::PRODUCT_GROUP_LINES_TABLE, 'position', $this->integer()->after('unit'));

        $this->populateTable();


        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m250106_140335_add_order_to_product_group_lines cannot be reverted.\n";
        return false;
    }

    private function populateTable() {

        $linesTable = self::PRODUCT_GROUP_LINES_TABLE;

        // Pre-populate the "order" column, grouping lines by groupId
        $this->execute("
            -- Step 1: Create a temporary table to store incremental position values
            CREATE TEMPORARY TABLE temp_ordered_lines AS
            SELECT id, ROW_NUMBER() OVER (PARTITION BY groupId ORDER BY id) AS rowNumber
            FROM $linesTable;

            -- Step 2: Update the main table using the temporary table
            UPDATE $linesTable AS pgl
            JOIN temp_ordered_lines AS tol
            ON pgl.id = tol.id
            SET pgl.position = tol.rowNumber;

            -- Step 3: Drop the temporary table
            DROP TEMPORARY TABLE temp_ordered_lines;
        ");
        
    }
}
