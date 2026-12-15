<?php

namespace modules\midcitycommerce\services;

use Craft;
use craft\elements\Entry;
use craft\elements\User;
use modules\midcitycommerce\elements\ShipVia;
use yii\base\Component;


/**
 *  @property-read  Entry   defaultBranch   get the default branch if no applicable branch is found
 */
class ShipViaService extends Component
{
    const DEFAULT_SHIP_VIA = 'OUR TRUCK 1';
    const DEFAULT_BRANCH_WAREHOUSE_ID = 1;
    const DEFAULT_WILL_CALL = [
        'label' => 'Will Call',
        'value' => 'WC WILL CALL'
    ];

    
    /**
     * @var Entry defaultBranch
     */
    private $_defaultBranch;



    /**
     * Get the default shipVia method for a given shipping method and user. First check the user's
     * customer account for an override, then check the account's branch for the default option
     * @param   string  $shippingMethod
     * @param   User    $user
     * @return  string
     */
    public function getShipViaID(string $shippingMethod, User $user): string {

        $method = strtolower($shippingMethod);

        if ($method == 'delivery') {
            // DELIVERY - ship via logic
            $shipVia = $this->getShipViaForUser($user);
            return $shipVia?->title ?? self::DEFAULT_SHIP_VIA;

        } else if (str_starts_with($method, 'will call')) {
            // WILL CALL - find by store
            $branchName = $this->_getBranchFromString($method);

            if (!$branchName) return self::DEFAULT_WILL_CALL['value'];

            $branch = Entry::find()
                ->section('stores')
                ->search("title:$branchName")
                ->one();

            $shipVia = $this->_getWillCallShipViaFromBranch($branch);
            return $shipVia?->title ?? self::DEFAULT_WILL_CALL['value'];

        } else {
            // DEFAULT - convert to uppercase
            return strtoupper($shippingMethod);
        }
    }


    /**
     * Get the default shipVia method for a given user. First check the user's customer account for an override, then check the account's branch for the default option
     * @param   User    $user
     * @return  ShipVia
     */
    public function getShipViaForUser(User $user): ?ShipVia
    {
        $account = $user->customerAccount->one();

        $shipVia = $account->shipViaSelector->one() ?? $account->storeSelector->one()?->shipViaSelector->one();

        return $shipVia;
    }

    /**
     * Get the will-call shipping option based on a user's branch. The label will display on the website front-end,
     * and the value should be the shipvia that will be sent to eclipse
     * @param   User    $user   the user placing the order
     * @return  array   params string $label and ShipVia $shipVia
     */
    public function getWillCallOption(User $user): array {

        // temporarily skip logic here and always use default will-call
        // todo - remove this once we re-establish logic for branch-based will-call shipVias
        return self::DEFAULT_WILL_CALL;

        $acct = $user->customerAccount->one();
        $branch = $acct?->storeSelector->one() ?? $this->defaultBranch;

        $shipVia = $this->_getWillCallShipViaFromBranch($branch);

        if (!$shipVia) {
            return self::DEFAULT_WILL_CALL;
        }

        // default - just say 'will call'
        $label = 'Will Call';
        if ($shipVia->storeSelector->one()->warehouseId != self::DEFAULT_BRANCH_WAREHOUSE_ID) {
            $label .= ' - ' . $shipVia->storeSelector->one()->title;
        }

        return [
            'label' => $label,
            'shipVia' => $shipVia,
        ];
    }

    // /**
    //  * Find will-call ship via option by branch
    //  * @param   ?string $branch (if null, search by default branch)
    //  */
    // public function findWillCallByBranch(?string $branch = null): ShipVia {

    //     if (!$branch) $branch = $this->defaultBranch;

    // }

    public function getDefaultBranch(): Entry {
        if (!$this->_defaultBranch) {
            $this->_defaultBranch = Entry::find()
                ->section('stores')
                ->warehouseId(self::DEFAULT_BRANCH_WAREHOUSE_ID)
                ->one();
        }

        return $this->_defaultBranch;
    }

    /**
     * @param   Entry   $branch
     * @return  ?ShipVia
     */
    private function _getWillCallShipViaFromBranch(Entry $branch): ?ShipVia {

        $shipVia = ShipVia::find()
            ->storeSelector($branch)
            ->search('title:WC *')
            ->cache()
            ->one();

        if (!$shipVia && $branch->id != $this->defaultBranch->id) {
            $shipVia = ShipVia::find()
                ->storeSelector($this->defaultBranch)
                ->search('title:WC *')
                ->cache()
                ->one();
        }

        return $shipVia;
    }

    /**
     * Get a branch name from an input will call string
     * @param   string  $str    'will call - xxxxx'
     * @return  ?string return xxxxxx, or null if not present
     */
    private function _getBranchFromString(string $str): ?string {

        $str_end = str_replace('will call', '', strtolower($str));

        preg_match('/[[:alpha:]]+/', $str_end, $matches);
        
        return $matches[0] ?? null;

    }
}
