<?php
    
namespace modules\midcitycommerce\helpers;

use Craft;
use craft\elements\User;
use modules\customeraccounts\elements\CustomerAccount;
use modules\midcitycommerce\models\OrderGeneration;

    class UserHelper {

        /**
         * @return  User|null
         */
        public static function authUser(): ?User {
            $userSession = Craft::$app->getUser();
            $user = $userSession->getIdentity();
            return $user;
        }

        /**
         * @param   User|null   $user   optional - will default to current user
         * @return  CustomerAccount|null
         */
        public static function currentAccount(?User $user = null): ?CustomerAccount {
            $user = $user ?? static::authUser();
            if (!$user) return null;

            return $user->customerAccount->one();
        }

        /**
         * Determine whether the current user is able to view a particular order generation
         * @param   OrderGeneration $orderGeneration
         * @return  bool
         */
        public static function canViewOrderGeneration(OrderGeneration $orderGeneration): bool {
            $user = self::authUser();
            if (!$user) return false;

            // can't view any order history
            if (!$user->can('mcc:view-order-history')) return false;

            // can view all customer orders (includes admins)
            if ($user->can('mcc:view-customer-orders')) return true;

            // at this point, we need to make sure the user has a customer account that matches the bill to
            $billTo = self::currentAccount()?->effectiveBillTo;
            if (!$billTo) return false;

            return $orderGeneration->billToId == $billTo;
        }
    }
?>