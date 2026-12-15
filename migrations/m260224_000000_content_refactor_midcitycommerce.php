<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Query;
use craft\migrations\BaseContentRefactorMigration;
use modules\midcitycommerce\elements\Order;
use modules\midcitycommerce\elements\OrderStatus;
use modules\midcitycommerce\elements\ProductPermissionTag;
use modules\midcitycommerce\elements\ShipVia;

/**
 * Content refactor migration for custom element types in the midcitycommerce module.
 *
 * Migrates field content from the legacy content table into the elements_sites.content
 * JSON column for: Order, OrderStatus, ProductPermissionTag, ShipVia.
 */
class m260224_000000_content_refactor_midcitycommerce extends BaseContentRefactorMigration
{
    public function safeUp(): bool
    {
        // Order — custom table is {{%commerce_orders}}, PK/FK to elements.id is `id`
        $this->updateElements(
            (new Query())->from('{{%commerce_orders}}'),
            Craft::$app->getFields()->getLayoutByType(Order::class),
        );

        // OrderStatus — custom table is {{%commerce_order_statuses}}
        $this->updateElements(
            (new Query())->from('{{%commerce_order_statuses}}'),
            Craft::$app->getFields()->getLayoutByType(OrderStatus::class),
        );

        
        // For ProductPermissionTag - fetch IDs first to avoid MySQL self-referencing UPDATE error
        $productPermissionTagIds = (new Query())
            ->select(['id'])
            ->from('{{%elements}}')
            ->where(['type' => ProductPermissionTag::class])
            ->column();

        $this->updateElements(
            $productPermissionTagIds,
            Craft::$app->getFields()->getLayoutByType(ProductPermissionTag::class),
        );

        // For ShipVia - same fix
        $shipViaIds = (new Query())
            ->select(['id'])
            ->from('{{%elements}}')
            ->where(['type' => ShipVia::class])
            ->column();

        $this->updateElements(
            $shipViaIds,
            Craft::$app->getFields()->getLayoutByType(ShipVia::class),
        );

        return true;
    }

    public function safeDown(): bool
    {
        echo "m260224_000000_content_refactor_midcitycommerce cannot be reverted.\n";
        return false;
    }
}
