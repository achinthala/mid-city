<?php

namespace modules\customeraccounts\fields;

use craft\fields\BaseRelationField;
use modules\customeraccounts\elements\CustomerAccount;

class CustomerAccounts extends BaseRelationField
{
    public static function displayName(): string
    {
        return 'Customer Accounts';
    }

    /**
     * @inheritdoc
     */
    public static function icon(): string
    {
        return 'users';
    }

    
    static function elementType(): string
    {
        return CustomerAccount::class;
    }

    public static function defaultSelectionLabel(): string
    {
        return 'Add an Account';
    }
}
