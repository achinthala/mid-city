<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m241213_195149_add_permission_tag_method_to_bulk_update migration.
 */
class m241213_195149_add_permission_tag_method_to_bulk_update extends Migration
{

    const TABLE = "{{%mc_bulk_edits}}";

    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $this->addColumn(self::TABLE, 'permissionTagsMethod', $this->string()->after('permissionTags'));

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m241213_195149_add_permission_tag_method_to_bulk_update cannot be reverted.\n";
        return false;
    }
}
