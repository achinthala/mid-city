<?php

namespace modules\customapi\services;

use Craft;
use craft\elements\User;
use craft\helpers\ArrayHelper;
use modules\customapi\elements\Product;
use modules\customeraccounts\elements\CustomerAccount;
use modules\customeraccounts\elements\ProductGroup;
use modules\customeraccounts\models\ProductGroupLine;
use modules\customeraccounts\services\ProductGroupLineService;
use yii\base\Component;


class ProductGroupsService extends Component
{

    /**
     * @param int   $groupId
     * @param bool  $withLines
     * @return ProductGroup   Will throw an Exception if not found
     */
    public function getGroupById(int $groupId, bool $withLines = false): ProductGroup
    {
        $group = ProductGroup::find()
            ->id($groupId)
            ->withLines($withLines)
            ->one();

        if (!$group) {
            throw new \Exception("Could not find product group with ID $groupId");
        }

        return $group;
    }

    /**
     * @param ?User $user   [optional] - will default to the current user if not provided
     * @return array
     */
    public function getGroups(?User $user = null): array
    {
        if (!$user) $user = $this->currentUser();
        if (!$user) return [];

        $customerAccount = $user->customerAccount->one();

        $productGroups = ProductGroup::find()
            ->accountId($customerAccount->eclipse_id)
            ->visibleTo($user->id)
            ->all();

        return $this->productGroupsResource($productGroups);
    }

    /**
     * @param int   $groupId    Product group ID
     * @return array            Product Group Details
     */
    public function getGroupDetails(int $groupId): object
    {
        // look up product group
        $group = $this->getGroupById($groupId);

        // confirm permission to take this action
        $this->confirmVisibility($group);

        // validate group quantities by increment constraints
        $group->validateQuantities();


        return $this->productGroupDetailsResource($group);
    }

    /**
     * @param array $params [optional] containing the following optional parameters:
     * - **`groupName`** – The title of the group (stored as groupName)
     * - **`description`** – The description of the group
     * @param ?User $user [optional] will default to the current user if not provided
     * @param ?CustomerAccount $customerAccount [optional] Directly identify the customer account and allow for a null user condition
     */
    public function createGroup(array $params = [], ?User $user = null, ?CustomerAccount $customerAccount = null)
    {
        if (!$customerAccount) {
            if (!$user) $user = $this->currentUser();
            if (!$user) throw new \Exception("A user or customer account is required");

            $customerAccount = $user->customerAccount->one();
            if (!$customerAccount) throw new \Exception("The user does not have a customer account");
        }

        //===== create new product group =====//

        // get parameters

        if (($params['category'] ?? null) == '__new__') {
            $params['category'] = $params['newCategory'] ?? null;
        }

        // do not allow private groups if there is no user
        if (!$user) $params['private'] = false;
        
        $productGroup = new ProductGroup([
            'accountId' => $customerAccount->eclipse_id,
            'description' => $params['description'] ?? '',
            'category' => $params['category'] ?? '',
            'private' => $params['private'] ?? false,
        ]);
        $productGroup->setOwner($user);

        //=== force UNIQUE group name ===//
        $groupName = $params['groupName'] ?? 'New Group';

        // // search groups with same name
        // $groups = ProductGroup::find()
        //     ->accountId($customerAccount->eclipse_id)
        //     ->nameSearch($groupName)
        //     ->all();


        // // search for matches, pull out number, and iterate to next one
        // $searchPattern = '/^' . preg_quote($groupName, '/') . '( \((\d+)\))?$/i';
        // $nextInt = 0;
        // foreach ($groups as $group) {
        //     preg_match($searchPattern, $group->name, $match);
        //     if (isset($match[0])) {
        //         if (isset($match[2]) && intval($match[2]) >= $nextInt) {
        //             $nextInt = intval($match[2]) + 1;
        //         } elseif ($nextInt == 0) {
        //             $nextInt = 1;
        //         }
        //     }
        // }

        // // set number if necessary, and set group name
        // if ($nextInt > 0) $groupName = "$groupName ($nextInt)";
        $productGroup->name = $groupName;

        Craft::$app->elements->saveElement($productGroup);

        $productIds = [];
        if (!empty($params['products'])) {
            $pgls = new ProductGroupLineService();

            // $productData = [];
            $products = $params['products'];

            foreach ($products as $product) {
                if (!isset($product['id'])) continue;

                $line = $pgls->createLineByItemId(null, $product['id'], $product['qty'] ?? 1, $product['unit'] ?? null, $productGroup);
                
                $pgls->saveLine($line);
                $productIds[$product['id']] = true;
            }
            $productIds = array_keys($productIds);
        }

        return [
            "message" => "Created new group '$productGroup->name'",
            "created_group" => [
                'id' => $productGroup->id,
                'name' => $productGroup->name,
                'category' => $productGroup->category,
                'description' => $productGroup->description,
                'private' => $productGroup->private,
                'productIDs' => $productIds,
            ],
        ];
    }

    /**
     * @param int   $groupId    Product group ID
     * @param array $params     Array of parameters to update. Supports the following properties:
     * - **`groupName`** – The title of the group (text)
     * - **`description`** – Group description (multiline text)
     */
    public function updateGroupDetails(int $groupId, array $params)
    {
        // look up product group
        $group = $this->getGroupById($groupId);

        // confirm permission to take this action
        $this->confirmOwnership($group);

        if (($params['category'] ?? null) == '__new__') {
            $params['category'] = $params['newCategory'] ?? null;
        }

        if (array_key_exists('category', $params) && empty($params['category'])) {
            $params['category'] = '';
        }

        // Set fields from params
        if (isset($params['groupName'])) $group->name = $params['groupName'];
        if (isset($params['category'])) $group->category = $params['category'];
        if (isset($params['description'])) $group->description = $params['description'];
        if (isset($params['private'])) $group->private = $params['private'];

        if (!empty($params['lines'])) {

            $linesData = $params['lines'];
            foreach($group->lines as $line) {
                if (!isset($linesData[$line->id])) continue;

                $lineData = $linesData[$line->id];


                // SET QTY
                $line->qty = $lineData['qty'] ?? $line->qty;
                // line will be automatically deleted if set to 0
                if ($line->qty == 0) continue;               
                
                // SET UNIT
                $line->unit = $lineData['unit'] ?? $line->unit;
                // if the current product group entry has no uom set, we'll use the default
                if (!$line->unit) {
                    // get default uom for product
                    $item = $line->item;
                    // take first unit or default unit
                    $line->unit = Product::getFirstAvailablePricingUnit($item)['unit'];
                }

                // SET POSITION
                $line->position = $lineData['position'] ?? $line->position;
            }
        }

        // save group
        Craft::$app->elements->saveElement($group);

        // return list of products in group
        return $this->productGroupDetailsResource($group);
    }

    /**
     * @param int   $groupId    product group ID
     * @param int   $itemId     product entry ID
     * @param int   $qty        [optional] quantity of product to add
     * @param ?string   $unit   [optional] unit of measurement
     * @param bool  $detailedResponse   [optional] whether to return details of line items, or just product ids
     */
    public function addToGroup(int $groupId, int $itemId, int $qty = 1, ?string $unit = null, bool $detailedResponse = false)
    {
        // negative or zero values not allowed
        if ($qty < 1) $qty = 1;
        $qty = round($qty);

        // look up product group
        $group = $this->getGroupById($groupId);

        // confirm permission to take this action
        $this->confirmOwnership($group);

        // look up product
        $product = Product::find()->id($itemId)->one();
        if (!$product) {
            throw new \Exception("Could not find product with ID $itemId");
        }

        $pgls = new ProductGroupLineService();
        $foundLine = $pgls->findProductInGroup($groupId, $itemId, $unit);

        if ($foundLine) {
            $foundLine->qty = $foundLine->qty + $qty;
        } else {
            // if no unit provided, find a default unit to apply
            if (!$unit) {
                $item = Product::find()->id($itemId)->one();
                $units = ($item instanceof Product) ? Product::getAvailablePricingUnits($item) : Product::DEFAULT_UOMS;
                $unit = $units[0]['unit'] ?? 'ea';
            }

            $foundLine = new ProductGroupLine([
                'groupId' => $groupId,
                'itemId' => $itemId,
                'productId' => $product->productId,
                'qty' => $qty,
                'unit' => $unit
            ]);
        }

        // save product group line
        $pgls->saveLine($foundLine);



        // check if we need to return more details
        if ($detailedResponse) {
            $group = ProductGroup::find()
                ->id($groupId)
                ->one();
            
            return $this->productGroupDetailsResource($group);
        }

        // return list of products in group
        return [
            // 'owner' => $group->groupOwner->one()?->email,
            // 'title' => $group->getFieldValue('groupName'),
            'products' => $pgls->getAllLineItemsByGroupId($groupId, true)
        ];
    }

    /**
     * Add multiple products to a product group
     * @param   int     $groupId
     * @param   array[] $products   requires arrays containing properties id (or itemId), unit (string), qty
     * @param bool  $detailedResponse   [optional] whether to return details of line items, or just product ids
     */
    public function addMultipleToGroup(int $groupId, array $products, bool $detailedResponse = false) {

        // look up product group
        $group = $this->getGroupById($groupId, true);

        // sort lines by item ID and unit for easy searching
        $sortedLines = [];
        foreach($group->lines as $line) {
            if (empty($sortedLines[$line->itemId])) $sortedLines[$line->itemId] = [];
            $sortedLines[$line->itemId][$line->unit] = $line;
        }
        

        // confirm permission to take this action
        $this->confirmOwnership($group);

        $pgls = new ProductGroupLineService();

        $errors = [];
        $successes = 0;

        foreach($products as $product) {

            // confirm details
            if (!is_array($product)) {
                $errors[] = "Formatting Error";
                continue;
            }

            // get data from product properties
            $itemId = $product['id'] ?? $product['itemId'] ?? null;
            $unit = $product['unit'] ?? null;
            $qty = intval( $product['qty'] ?? 1);

            // validate data
            if (!$itemId) {
                $title = $product['title'] ?? null;
                $errors[] = $title ? "Product \"$title\" is not available for web orders" : "No product ID given";
                continue;
            }
            if ($qty < 1) $qty = 1;

            // look up product
            $product = Product::find()->id($itemId)->one();
            if (!$product) {
                $errors[] = "Could not find product with ID $itemId";
                continue;
            }

            // check if we have this product in the group
            if ($unit) {
                $lineByUnit = $sortedLines[$itemId] ?? [];
                $foundLine = reset($lineByUnit) ?: null;
            } else {
                $foundLine = $sortedLines[$itemId][$unit] ?? null;
            }

            if ($foundLine) {
                $foundLine->qty = $foundLine->qty + $qty;
            } else {
                // if no unit provided, find a default unit to apply
                if (!$unit) {
                    $item = Product::find()->id($itemId)->one();
                    $units = ($item instanceof Product) ? Product::getAvailablePricingUnits($item) : Product::DEFAULT_UOMS;
                    $unit = $units[0]['unit'] ?? 'ea';
                }

                $foundLine = new ProductGroupLine([
                    'groupId' => $groupId,
                    'itemId' => $itemId,
                    'productId' => $product->productId,
                    'qty' => $qty,
                    'unit' => $unit
                ]);
            }

            // save product group line
            $pgls->saveLine($foundLine);

            $successes++;
        }


        // check if we need to return more details
        $return = [
            'success' => $successes > 0,
            'errors' => $errors
        ];

        if ($detailedResponse) {
            $group = ProductGroup::find()
                ->id($groupId)
                ->one();
            
            $return['product_group'] = $this->productGroupDetailsResource($group);
        } else {
            $return['products'] = $pgls->getAllLineItemsByGroupId($groupId, true);
        }

        return $return;
    }

    /**
     * @param int $groupId
     * @param int[] $lineIds   array of ids to delete
     */
    public function deleteLinesFromGroup(int $groupId, array $lineIds)
    {
        // look up product group
        $group = $this->getGroupById($groupId);

        // confirm permission to take this action
        $this->confirmOwnership($group);

        $pgls = new ProductGroupLineService();
        if (!$pgls->deleteLinesFromGroup($group, $lineIds)) {
            throw new \Exception("An error occurred and the items were not removed from group '$group->name'");
        }

        // return updated group
        return $this->productGroupDetailsResource($group);
    }



    /**
     * @param int       $groupId
     * @return array    contains 'message' property to confirm deletion
     */
    public function deleteGroup(int $groupId): array
    {
        // look up product group
        $group = ProductGroup::find()
            ->id($groupId)
            ->one();

        if (!$group) {
            throw new \Exception("Could not find product group with ID $groupId");
        }

        // confirm permission to take this action
        $this->confirmOwnership($group);


        // Try to delete it
        if (!Craft::$app->elements->deleteElement($group) ) {
            throw new \Exception("Could not delete product group '$group->name'");
        }

        // return list of products in group
        return [
            'message' => 'deleted'
        ];
    }


    /**
     * @return User retrieves the currently logged in User element
     */
    private function currentUser(): ?User
    {
        $userSession = Craft::$app->getUser();
        $user = $userSession->getIdentity();
        return $user;
    }

    /**
     * Check whether the current user created the group (and can make edits)
     * @param ProductGroup $group
     */
    private function confirmOwnership(ProductGroup $group)
    {
        // Console requests should bypass this check
        if (Craft::$app->getRequest()->getIsConsoleRequest()) return;

        if (!$this->_canEdit($group)) throw new \Exception("You are not allowed to update this product group");
    }

    /**
     * Check whether the current user can view the group
     * @param ProductGroup  $group
     * @param bool          $returnBool [optional] - if ownership is not confirmed, return a boolean value. default: false (will throw an Exception)
     */
    private function confirmVisibility(ProductGroup $group, bool $returnBool = false): bool
    {
        $confirmed =
            $this->_canEdit($group) ||
            (!$group->private && ($group->accountId == $this->currentUser()?->customerAccount->one()?->eclipse_id));

        if (!$confirmed && !$returnBool) throw new \Exception("You are not allowed to view this product group");

        return $confirmed;
    }


    /**
     * Get standard formatted data for a product group to return to api as JSON
     * @param ProductGroup[] $groups  array of product group elements
     * @return array  array of product group basic details
     */
    private function productGroupsResource(array $groups): array
    {

        return array_map(function ($group) {
            $lines = $group->lines;
            $itemIds = ArrayHelper::getColumn($lines, 'itemId');

            $productsByUnit = [];
            foreach ($lines as $line) {
                $product = $line->item;
                if (!$product) continue;

                $uom = Product::getUomByName($product, $line->unit);

                if (!isset($productsByUnit[$product->id])) {
                    $productsByUnit[$product->id] = [];
                }

                $productsByUnit[$product->id][$uom['um']] = $line->qty;
            }

            return (object)[
                'id' => $group->id,
                'name' => $group->name,
                'category' => $group->category,
                'description' => $group->description,
                'productIDs' => $itemIds,
                'productsByUnit' => $productsByUnit,
                'editable' => $this->_canEdit($group),
                'updated' => $group->dateUpdated
            ];
        }, $groups);
    }


    /**
     * Get standard formatted data for a product group to return to api as JSON
     * @param ProductGroup $group
     * @return object
     */
    private function productGroupDetailsResource(ProductGroup $group): object
    {
        $productsArray = array_map(function ($line) {

            return [
                'id' => $line->id,
                'product' => $line->product,
                'qty' => $line->qty,
                'pricing_uom' => $line->uomArray,
                'position' => $line->position,
            ];
        }, $group->lines);

        return (object)[
            'id' => $group->id,
            'name' => $group->name,
            'category' => $group->category,
            'description' => $group->description,
            'private' => $group->private,
            'owner' => $group->owner ? [
                'name' => $group->owner->fullName,
                'id' => $group->owner->id,
            ] : null,
            'editable' => $this->_canEdit($group),
            'products' => $productsArray,
        ];
    }

    /**
     * Check whether the current user can edit a group
     * Returns true if the user is the owner, or is the super user of the customer account
     * @param   ProductGroup $group
     * @return  bool
     */
    private function _canEdit(ProductGroup $group): bool
    {
        $userId = $this->currentUser()?->id;

        $superUser = $group->customerAccount->superUser->one();
        if ($superUser && $superUser->id == $userId) return true;

        return $userId == $group->ownerId;
    }
}
