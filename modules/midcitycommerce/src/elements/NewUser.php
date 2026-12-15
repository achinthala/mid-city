<?php

namespace modules\midcitycommerce\elements;

use craft\elements\User;

class NewUser extends User {

    const DEFAULT_NEW_USER_PERMISSIONS = ['mcc:view-account-inquiry', 'mcc:view-product-prices', 'mcc:submit-orders', 'mcc:view-order-history'];

    /**
     * Returns whether the user has permission to perform a given action.
     *
     * @param string $permission
     * @return bool
     */
    public function can(string $permission): bool
    {
        $result = parent::can($permission);

        if (!$result && !$this->id) {
            $result = in_array($permission, self::DEFAULT_NEW_USER_PERMISSIONS);
        }

        return $result;
    }
}