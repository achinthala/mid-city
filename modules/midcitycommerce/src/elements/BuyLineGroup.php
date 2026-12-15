<?php

namespace modules\midcitycommerce\elements;

use Craft;
use craft\base\Element;
use craft\elements\User;
use craft\helpers\UrlHelper;
use modules\customapi\elements\Product;
use modules\customeraccounts\elements\CustomerAccount;
use modules\midcitycommerce\db\Table;
use modules\midcitycommerce\elements\db\BuyLineGroupQuery;

/**
 * BuyLineGroup model
 *
 * @property string[] $buyLineIdsArray
 * @property int $customerCount
 * @property int $productCount
 * @property int[] $relatedAccountIds
 * @property CustomerAccount[] $relatedCustomerAccounts
 * @property int[] $relatedProductIds
 * @property Entry[] $relatedProducts
 */

class BuyLineGroup extends Element
{

    /**
     * @var string description
     */
    public $description;

    /**
     * @var string buyLineIds
     */
    public $buyLineIds;

    /**
     * @var int[] relatedAccountIds
     */
    private $_relatedAccountIds;

    /**
     * @var CustomerAccount[] relatedCustomerAccounts
     */
    private $_relatedCustomerAccounts;

    /**
     * @var int[] relatedProductIds
     */
    private $_relatedProductIds;

    /**
     * @var Entry[] relatedProducts
     */
    private $_relatedProducts;


    /**
     * @inheritdoc
     */
    public static function displayName(): string
    {
        return 'Buy Line Group';
    }

    /**
     * @inheritdoc
     */
    public static function pluralDisplayName(): string
    {
        return 'Buy Line Groups';
    }

    public static function hasTitles(): bool
    {
        return true;
    }

    // computed fields

    public function getBuyLineIdsArray(): array {
        return explode(",", str_replace(" ", "", $this->buyLineIds));
    }

    public function getCustomerCount(): int
    {
        if ($this->_relatedAccountIds) {
            return count($this->relatedAccountIds);
        } else {
            $customerCount = CustomerAccount::find()
                ->permissionTags($this->id)
                ->cache()
                ->count();

            return $customerCount;
        }
    }

    /**
     * @return int[]
     */
    public function getRelatedAccountIds(): array
    {
        if (null === $this->_relatedAccountIds) {
            $this->_relatedAccountIds = CustomerAccount::find()
                ->permissionTags($this)
                ->orderBy('title ASC')
                ->cache()
                ->ids();
        }

        return $this->_relatedAccountIds;
    }

    /**
     * @return CustomerAccount[]
     */
    public function getRelatedCustomerAccounts(): array
    {
        if (null === $this->_relatedCustomerAccounts) {
            $this->_relatedCustomerAccounts = CustomerAccount::find()
                ->id($this->relatedAccountIds)
                ->orderBy('fullName ASC')
                ->cache()
                ->all();
        }

        return $this->_relatedCustomerAccounts;
    }

    /**
     * @return int[]
     */
    public function getRelatedProductIds(): array
    {
        if (null === $this->_relatedProductIds) {

            $buyLineQuery = array_merge(
                ['OR'],
                $this->buyLineIdsArray
            );

            $this->_relatedProductIds = Product::find()
                ->buyLineId($buyLineQuery)
                ->orderBy('title ASC')
                ->cache()
                ->ids();
        }

        return $this->_relatedProductIds;
    }

    /**
     * @return Product[]
     */
    public function getRelatedProducts(): array
    {
        if (null === $this->_relatedProducts) {
            $this->_relatedProducts = Product::find()
                ->id($this->relatedProductIds)
                ->orderBy('title ASC')
                ->cache()
                ->all();
        }

        return $this->_relatedProducts;
    }

    public function getProductCount(): int
    {
        if ($this->_relatedProductIds) {
            return count($this->relatedProductIds);
        } else {
            $buyLineQuery = array_merge(
                ['OR'],
                $this->buyLineIdsArray
            );
            $productCount = Product::find()
                ->buyLineId($buyLineQuery)
                ->cache()
                ->count();

            return $productCount;
        }
    }

    /**
     * @return object
     */
    public function getAsResource(): object
    {
        return (object)[
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'buyLineIds' => $this->buyLineIds,
        ];
    }


    protected static function defineSearchableAttributes(): array
    {
        return ['title', 'description', 'buyLineIds'];
    }

    public function afterSave(bool $isNew): void
    {
        $fields = [
            'description' => $this->description,
            'buyLineIds' => $this->buyLineIds,
        ];

        if ($isNew) {

            $newStatus = array_merge([
                'id' => $this->id,
            ], $fields);

            Craft::$app->db->createCommand()
                ->insert(Table::BUY_LINE_GROUPS, $newStatus)
                ->execute();
        } else {
            Craft::$app->db->createCommand()
                ->update(Table::BUY_LINE_GROUPS, $fields, ['id' => $this->id])
                ->execute();
        }

        parent::afterSave($isNew);
    }

    public static function find(): BuyLineGroupQuery
    {
        return new BuyLineGroupQuery(static::class);
    }


    // public function beforeSave(bool $isNew): bool
    // {
    //     // run parent beforeSave, return isValid
    //     $isValid = parent::beforeSave($isNew);

    //     $this->validate();
    //     if ($this->hasErrors()) return $isValid;

    //     if (!$isNew) {
    //         $this->_saveRelatedElements();
    //     }

    //     return $isValid;
    // }

    // public function afterSave(bool $isNew): void
    // {
    //     if ($isNew) {
    //         $this->_saveRelatedElements();
    //     }
    // }


    protected static function defineTableAttributes(): array
    {
        return [
            'description' => 'Description',
            'buyLineIds' => 'Buy Line Ids',
            'productCount' => 'Product Count',
            // 'customerCount' => 'Customer Count',
            'dateCreated' => 'Date Created',
            'dateUpdated' => 'Date Updated'
        ];
    }

    protected static function defineDefaultTableAttributes(string $source): array
    {
        return ['description', 'productCount'];
    }

    protected function attributeHtml(string $attribute): string
    {
        switch ($attribute) {
            case 'description':
                if (strlen($this->description) > 15) return substr($this->description, 0, 15) . "...";
                break;
            case 'buyLineIds':
                if (count($this->buyLineIdsArray) > 2) {
                    $arr = array_slice($this->buyLineIdsArray, 0, 2);
                    return join(", ", $arr) . "...";
                }
                break;
        }

        return parent::attributeHtml($attribute);
    }

    protected static function defineSortOptions(): array
    {
        return [
            'title' => Craft::t('app', 'Title'),
            'dateCreated' => 'Date Created',
            'dateUpdated' => 'Date Updated'
        ];
    }

    protected static function defineSources(string $context = null): array
    {
        return [
            [
                'key' => '*',
                'label' => 'All Groups',
                'criteria' => [],
            ],
        ];
    }



    /**
     * @inheritdoc
     */
    public function canView(User $user): bool
    {
        return $user->can('mcc:view-buy-line-groups');
    }

    /**
     * @inheritdoc
     */
    public function canSave(User $user): bool
    {
        return $user->can('mcc:save-buy-line-groups');
    }

    /**
     * @inheritdoc
     */
    public function canDuplicate(User $user): bool
    {
        return $user->can('mcc:create-buy-line-groups');
    }

    /**
     * @inheritdoc
     */
    public function canDelete(User $user): bool
    {
        return $user->can('mcc:delete-buy-line-groups');
    }


    protected function cpEditUrl(): ?string
    {
        return UrlHelper::cpUrl('commerce/buy-line-groups/' . $this->id);
    }

    /**
     * Returns element metadata that should be shown within the editor sidebar.
     *
     * @return array The data, with keys representing the labels. The values can either be strings or callables.
     * If a value is `false`, it will be omitted.
     * @since 3.7.0
     */
    protected function metadata(): array
    {
        return [
            'Title' => $this->title,
            'Buy Line Ids' => $this->buyLineIds
        ];
    }


    /**
     * @inheritdoc
     */
    protected function defineRules(): array
    {
        $rules = parent::defineRules();

        // Example: Make 'myField' required
        $rules[] = [['description', 'buyLineIds'], 'required'];

        return $rules;
    }



    // /**
    //  * @inheritdoc
    //  */
    // public static function actions(string $source): array
    // {
    //     $actions = [];

    //     $user = Craft::$app->getUser()->getIdentity();


    //     // See if they have the required permission
    //     if ($user->can('mcc:save-buy-line-groups')) {
    //         // Edit
    //         $actions[] = Craft::$app->getElements()->createAction(
    //             [
    //                 'type' => Edit::class,
    //                 'label' => "Edit Buy Line Group",
    //             ]
    //         );
    //     }

    //     // // Duplicate
    //     // if (
    //     //     $user->can("mcc:create-buy-line-groups") &&
    //     //     $user->can("mcc:save-buy-line-groups")
    //     // ) {
    //     //     $actions[] = Duplicate::class;
    //     // }

    //     // See if they have the required permission
    //     if ($user->can('mcc:delete-buy-line-groups')) {
    //         // Delete
    //         $actions[] = DeleteProductPermissionTag::class;
    //     }


    //     // Give plugins a chance to modify them
    //     $event = new RegisterElementActionsEvent([
    //         'source' => $source,
    //         'actions' => $actions,
    //     ]);
    //     Event::trigger(static::class, self::EVENT_REGISTER_ACTIONS, $event);

    //     return $event->actions;
    // }


    // === Private Methods === //
}
