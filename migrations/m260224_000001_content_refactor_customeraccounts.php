<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Query;
use craft\migrations\BaseContentRefactorMigration;
use modules\customeraccounts\elements\CustomerAccount;

/**
 * Content refactor migration for custom element types in the customeraccounts module.
 *
 * Migrates field content from the legacy content table into the elements_sites.content
 * JSON column for: CustomerAccount.
 *
 * Note: FeedmeCustomerAccount is a Feed Me adapter that delegates to CustomerAccount
 * and is not persisted as its own element type — no migration needed for it.
 */
class m260224_000001_content_refactor_customeraccounts extends BaseContentRefactorMigration
{
    public function safeUp(): bool
    {
        // CustomerAccount — custom table is {{%customer_accounts}}, PK/FK to elements.id is `id`
        $this->updateElements(
            (new Query())->from('{{%customer_accounts}}'),
            Craft::$app->getFields()->getLayoutByType(CustomerAccount::class),
        );

        return true;
    }

    public function safeDown(): bool
    {
        echo "m260224_000001_content_refactor_customeraccounts cannot be reverted.\n";
        return false;
    }
}
