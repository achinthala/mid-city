<?php

namespace modules\customeraccounts\services;

use Craft;
use yii\base\Component;
use craft\elements\Entry;
use craft\elements\User;
use modules\customeraccounts\elements\CustomerAccount;
use modules\midcitycommerce\helpers\BuyLineHelper;

/**
 *  @property-read  ?CustomerAccount    myCustomerAccount   the user's customer account (mainly for internal reference)
 *  @property-read  ?array              buyLineRestrictions the user's buyLineAccess properties, set on the customer account
 *  @property-read  ?Entry              myStore             the user's store set on their customer account
 *  @property-read  ?int                myStoreId
 *  @property-read  ?string             myStoreLabel
 *  @property-read  ?object             myStoreManager      includes name, email, and phone
 *  @property-read  array               myShippingAddresses
 */
class AccountsService extends Component
{
    /**
     * @var Entry
     */
    private $_myStore;

    /**
     * @var CustomerAccount
     */
    private $_customerAccount;

    /**
     * @var array
     */
    private $_myShippingAddresses;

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
    public function getMyCustomerAccount(): ?CustomerAccount {
        if (!$this->_customerAccount) {
            $this->_customerAccount = $this->user?->customerAccount->one();
        }

        return $this->_customerAccount;
    }

    /**
     * @return  ?array  return the formatted results for buyLineAccess
     */
    public function getBuyLineRestrictions(): ?array {
        $account = $this->myCustomerAccount;
        return BuyLineHelper::formatBuyLineFieldForApi( $account?->buyLineAccess );
    }

    /**
     * @return ?Entry selected branch for the customer account
     */
    public function getMyStore(): ?Entry {
        if (!$this->_myStore) {

            // get selected store information
            $this->_myStore = $this->myCustomerAccount?->storeSelector->one();
        }

        return $this->_myStore;
    }

    /**
     * @return ?int store warehouse ID
     */
    public function getMyStoreId(): ?int {
        return $this->myStore?->warehouseId;
    }

    /**
     * @return ?string store label
     */
    public function getMyStoreLabel(): ?string {

        if (!$this->myStore) return null;

        return $this->myStore->title . ", " . $this->myStore->address->state;
    }
    /**
     * @return ?object store manager
     */
    public function getMyStoreManager(): ?object {

        if (!$this->myStore) return null;

        $manager = $this->myStore->manager->one();
        if (!$manager) return null;

        return (object)[
            'name' => $manager->fullName,
            'email' => $manager->email,
            'phone' => $manager->phone
        ];
    }

    /**
     * Get allowed shipping addresses for the current user
     * @return array
     */
    public function getMyShippingAddresses(): array {
        if (!$this->_myShippingAddresses) {

            if ($this->myCustomerAccount) {

                $this->_myShippingAddresses = $this->getFormattedAddressesForAccount($this->myCustomerAccount);

                foreach($this->myCustomerAccount->relatedAccounts->all() as $relatedAccount) {
                    $relatedAddresses = $this->getFormattedAddressesForAccount($relatedAccount);

                    $this->_myShippingAddresses = array_merge(
                        $this->_myShippingAddresses,
                        $relatedAddresses
                    );
                }

                // TODO filter empty addresses?
            } else {
                $this->_myShippingAddresses = [];
            }

        }

        return $this->_myShippingAddresses;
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
    public function setUser(User $user = null): AccountsService {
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


    /**
     * Get billing and additional shipping addresses for an account, and add shipToId as a property
     * @param   CustomerAccount $account
     * @return  object[]
     */
    private function getFormattedAddressesForAccount(CustomerAccount $account):array {
        if ( !$account->isWebShipTo ) return [];

        $addresses = array_merge(
            [$account->billingAddress], // billing
            array_map(fn($addr) => $addr->address, $account->alternateShippingAddresses->all()) //additional shipping
        );

        $addressObjects = array_map(function($address) use($account) {
            // $address->shipToId = $account->eclipse_id;
            // return $address;
            return (object) [
                'street1' => $address->street1,
                'street2' => $address->street2,
                'city' => $address->city,
                'state' => $address->state,
                'zip' => $address->zip,
                'country' => $address->country,
                'shipToId' => $account->eclipse_id,
                'shippingName' => $account->title,
            ];
        }, $addresses);

        // filter out anything with no street address
        return array_values( array_filter( $addressObjects, fn($addr) => $addr->street1 ) );
    }


}
