<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m231009_211413_upgrade_order_line_note_to_text migration.
 */
class m231009_211413_upgrade_order_line_note_to_text extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $linesTable = '{{%commerce_lineitems}}';
        $this->alterColumn($linesTable, 'note', $this->text() );

        echo "note column successfully updated to type 'TEXT'.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m231009_211413_upgrade_order_line_note_to_text cannot be reverted.\n";
        return false;
    }
}
