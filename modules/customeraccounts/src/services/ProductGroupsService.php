<?php

namespace modules\customeraccounts\services;

use Craft;
use yii\base\Component;
use craft\elements\Entry;
use craft\elements\User;
use modules\customeraccounts\elements\CustomerAccount;

/**
 *  @property-read  ?CustomerAccount $customerAccount the user's customer account (mainly for internal reference)
 */
class ProductGroupsService extends Component
{
    /**
     * @var CustomerAccount
     */
    private $_customerAccount;

    /**
     * @var ?User currently logged in user
     */
    private $_user;

    // Public Methods
    // =========================================================================


    /**
     * @inheritdoc
     */
    public function __construct($config = [])
    {
        $this->user = $config['user'] ?? $this->getCurrentUser();
        parent::__construct($config);
    }

    /**
     * @return ?CustomerAccount
     */
    public function getCustomerAccount(): ?CustomerAccount {
        if (!$this->_customerAccount) {
            $this->_customerAccount = $this->user?->customerAccount->one();
        }

        return $this->_customerAccount;
    }


    /**
     * @return ?User
     */
    public function getUser(): ?User {
        return $this->_user;
    }

    /**
     * @param User $user
     */
    public function setUser(User $user = null): ProductGroupsService {
        $this->_user = $user ?? $this->getCurrentUser();
        $this->_customerAccount = null;

        return $this;
    }


    // PRIVATE METHODS

    /**
     * get the currently logged in system user
     * @return ?User
     */
    private function getCurrentUser(): ?User {
        // get auth user
        $userSession = Craft::$app->getUser();
        return $userSession->getIdentity();
    }


}
