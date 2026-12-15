<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;
use modules\midcitycommerce\db\Table;

/**
 * m230612_181418_add_generation_id_to_order_lines migration.
 */
class m230612_181418_add_generation_id_to_order_lines extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...
        $table = "{{%commerce_lineitems}}";
        $this->addColumn($table, 'eclipseOid', $this->string()->after('orderId'));
        $this->addColumn($table, 'generationId', $this->integer()->notNull()->defaultValue(1)->after('eclipseOid'));


        // creates index for column `eclipseOid`
        $this->createIndex(
            'line_item_eclipse_order_id',
            $table,
            'eclipseOid'
        );

        // // creates index for column `generationId` that relates to eclipseOid
        // // this is duplicated in the next migration. Removed as of 2023-10-06
        // $this->createIndex(
        //     'line_item_order_generation_index',
        //     $table,
        //     ['eclipseOid','generationId']
        // );


        echo "commerce_order_lines table updated to include generation id.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230612_181418_add_generation_id_to_order_lines cannot be reverted.\n";
        return false;
    }
}
