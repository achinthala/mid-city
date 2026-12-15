<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m260408_141935_add_email_and_reverted_properties_to_product_group_replacement migration.
 */
class m260408_141935_add_email_and_reverted_properties_to_product_group_replacement extends Migration
{
    const TABLE = "{{%mc_product_group_replacement}}";

    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $this->addColumn(self::TABLE, 'emailSent', $this->boolean()->notNull()->defaultValue(false)->after('itemsUpdated'));
        $this->addColumn(self::TABLE, 'emailBody', $this->string()->after('emailSent'));
        $this->addColumn(self::TABLE, 'reverted', $this->boolean()->notNull()->defaultValue(false)->after('emailBody'));

        // add index for reverted column
        $this->createIndex(
            null,
            self::TABLE,
            'reverted'
        );

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m260408_141935_add_email_and_reverted_properties_to_product_group_replacement cannot be reverted.\n";
        return false;
    }
}
