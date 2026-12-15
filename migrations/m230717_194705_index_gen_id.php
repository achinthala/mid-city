<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;

/**
 * m230717_194705_index_gen_id migration.
 */
class m230717_194705_index_gen_id extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Place migration code here...

        $genTable = '{{%commerce_order_generations}}';

        $this->dropIndexIfExists($genTable, 'invoiceNumber');
        $this->dropIndexIfExists($genTable, ['eclipseOid', 'invoiceNumber']);

        echo "invoiceNumber indeces removed from commerce_order_generations table.\n";

        $this->createIndex(
            'generation_id_index',
            $genTable,
            'generationId'
        );
        echo "generation id index added to commerce_order_generations table.\n";

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m230717_194705_index_gen_id cannot be reverted.\n";
        return false;
    }
}
