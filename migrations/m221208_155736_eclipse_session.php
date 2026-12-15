<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m221208_155736_eclipse_session migration.
 */
class m221208_155736_eclipse_session extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...

        if (!$this->db->tableExists('{{%eclipse_session}}')) {
            // create the products table
            $this->createTable('{{%eclipse_session}}', [
                'id int NOT NULL AUTO_INCREMENT',
                'username' => $this->string()->notNull(),
                'session_token' => $this->string(),
                'refresh_token' => $this->string(),
                'refreshing' => $this->dateTime(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'PRIMARY KEY(id)',
            ]);
        }
        echo "eclipse_session table created.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m221208_155736_eclipse_session cannot be reverted.\n";
        return false;
    }
}
