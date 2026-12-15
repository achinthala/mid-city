<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m230526_122606_updatePONumberType migration.
 */
class m230526_122606_updatePONumberType extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        $table = '{{%commerce_orders}}';
        $this->alterColumn($table, 'customerPONumber', $this->string() );

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230526_122606_updatePONumberType cannot be reverted.\n";
        return false;
    }
}
