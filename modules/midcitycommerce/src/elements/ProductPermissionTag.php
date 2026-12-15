<?php

namespace modules\midcitycommerce\elements;

use Craft;
use craft\base\Element;
use craft\elements\actions\Duplicate;
use craft\elements\actions\Edit;
use craft\elements\User;
use craft\events\RegisterElementActionsEvent;
use craft\helpers\UrlHelper;
use craft\models\FieldLayout;
use modules\customapi\elements\Product;
use modules\customeraccounts\elements\CustomerAccount;
use modules\midcitycommerce\elements\actions\DeleteProductPermissionTag;
use yii\base\Event;


/**
 * ProductPermissionTag model
 *
 * @property int $customerCount
 * @property int $productCount
 * @property int[] $relatedAccountIds
 * @property CustomerAccount[] $relatedCustomerAccounts
 * @property int[] $relatedProductIds
 * @property Entry[] $relatedProducts
 * @property string $defaultRestrictedMessage
 * @property object $asResource
 */

class ProductPermissionTag extends Element
{

    /**
     * @inheritdoc
     */
    public function __construct($config = [])
    {
        parent::__construct($config);

        $this->setRelatedSelectors();
    }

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
        return 'Product Certification Tag';
    }

    /**
     * @inheritdoc
     */
    public static function pluralDisplayName(): string
    {
        return 'Product Certification Tags';
    }

    public static function hasTitles(): bool
    {
        return true;
    }

    // computed fields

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

    public function getProductCount(): int
    {
        if ($this->_relatedProductIds) {
            return count($this->relatedProductIds);
        } else {
            $productCount = Product::find()
                ->permissionTags($this->id)
                ->cache()
                ->count();

            return $productCount;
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
            $this->_relatedProductIds = Product::find()
                ->permissionTags($this)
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

    /**
     * @return string
     */
    public function getDefaultRestrictedMessage(): string
    {
        return $this->title . " certification is required to purchase this item.";
    }

    /**
     * @return object
     */
    public function getAsResource(): object
    {
        return (object)[
            'title' => $this->title,
            'id' => $this->id,
            'restrictedMessage' => $this->restrictedMessage ?? $this->defaultRestrictedMessage,
        ];
    }


    /**
     * Update fields "accountSelector" and "productSelector" with related elements (used for mass-update assignments)
     * @return ProductPermissionTag returns $this
     */
    public function setRelatedSelectors()
    {
        $this
            ->setRelatedCustomerAccountSelector()
            ->setRelatedProductSelector();

        return $this;
    }

    /**
     * Update field "customerAccountSelector" with related users (used for mass-update assignments)
     * @return ProductPermissionTag returns $this
     */
    public function setRelatedCustomerAccountSelector()
    {
        $this->setFieldValue('customerAccountSelector', $this->relatedAccountIds);
        return $this;
    }

    /**
     * Update field "productSelector" with related products (used for mass-update assignments)
     * @return ProductPermissionTag returns $this
     */
    public function setRelatedProductSelector()
    {
        $this->setFieldValue('productSelector', $this->relatedProductIds);
        return $this;
    }


    protected static function defineSearchableAttributes(): array
    {
        return ['title'];
    }


    public function beforeSave(bool $isNew): bool
    {
        // run parent beforeSave, return isValid
        $isValid = parent::beforeSave($isNew);

        $this->validate();
        if ($this->hasErrors()) return $isValid;

        if (!$isNew) {
            $this->_saveRelatedElements();
        }

        return $isValid;
    }

    public function afterSave(bool $isNew): void
    {
        if ($isNew) {
            $this->_saveRelatedElements();
        }
    }


    public function getFieldLayout(): ?FieldLayout
    {
        return Craft::$app->fields->getLayoutByType(ProductPermissionTag::class);
    }

    protected static function defineTableAttributes(): array
    {
        return [
            'productCount' => 'Product Count',
            'customerCount' => 'Customer Count',
            'dateCreated' => 'Date Created',
            'dateUpdated' => 'Date Updated'
        ];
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
                'label' => 'All Tags',
                'criteria' => [],
            ],
        ];
    }



    /**
     * @inheritdoc
     */
    public function canView(User $user): bool
    {
        return $user->can('mcc:view-product-permission-tags');
    }

    /**
     * @inheritdoc
     */
    public function canSave(User $user): bool
    {
        return $user->can('mcc:save-product-permission-tags');
    }

    /**
     * @inheritdoc
     */
    public function canDuplicate(User $user): bool
    {
        return $user->can('mcc:create-product-permission-tags');
    }

    /**
     * @inheritdoc
     */
    public function canDelete(User $user): bool
    {
        return $user->can('mcc:delete-product-permission-tags');
    }


    protected function cpEditUrl(): ?string
    {
        return UrlHelper::cpUrl('commerce/product-certifications/' . $this->id);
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
        ];
    }


    /**
     * @inheritdoc
     */
    public static function actions(string $source): array
    {
        $actions = [];

        $user = Craft::$app->getUser()->getIdentity();


        // See if they have the required permission
        if ($user->can('mcc:save-product-permission-tags')) {
            // Edit
            $actions[] = Craft::$app->getElements()->createAction(
                [
                    'type' => Edit::class,
                    'label' => "Edit Product Certification Tag",
                ]
            );
        }

        // // Duplicate
        // if (
        //     $user->can("mcc:create-product-permission-tags") &&
        //     $user->can("mcc:save-product-permission-tags")
        // ) {
        //     $actions[] = Duplicate::class;
        // }

        // See if they have the required permission
        if ($user->can('mcc:delete-product-permission-tags')) {
            // Delete
            $actions[] = DeleteProductPermissionTag::class;
        }


        // Give plugins a chance to modify them
        $event = new RegisterElementActionsEvent([
            'source' => $source,
            'actions' => $actions,
        ]);
        Event::trigger(static::class, self::EVENT_REGISTER_ACTIONS, $event);

        return $event->actions;
    }


    // === Private Methods === //

    /**
     * 
     */
    private function _saveRelatedElements()
    {
        // apply selector fields
        $this->_applyProductSelections();
        $this->_applyCustomerAccountSelections();

        // clear selector values
        $this->setFieldValue('customerAccountSelector', []);
        $this->setFieldValue('productSelector', []);
    }


    /**
     * Use the values from the customer account selector to apply or remove the permission tag from related customer accounts accordingly
     */
    private function _applyCustomerAccountSelections()
    {
        $selectedIds = $this->getFieldValue('customerAccountSelector')->ids();

        $add = array_diff($selectedIds, $this->relatedAccountIds);
        $remove = array_diff($this->relatedAccountIds, $selectedIds);

        foreach ($add as $id) {
            $account = CustomerAccount::find()->id($id)->one();

            if ($account) {
                $tags = $account->getFieldValue('permissionTags')->ids();
                array_push($tags, $this->id);
                $account->setFieldValue('permissionTags', $tags);
                Craft::$app->elements->saveElement($account);
            }
        }

        foreach ($remove as $id) {
            $account = CustomerAccount::find()->id($id)->one();

            if ($account) {
                $tags = $account->getFieldValue('permissionTags')->ids();
                $tags = array_filter($tags, function ($t) {
                    return $t != $this->id;
                });
                $account->setFieldValue('permissionTags', array_values($tags));
                Craft::$app->elements->saveElement($account);
            }
        }
    }

    /**
     * Use the values from the product selector to apply or remove the permission tag from related products accordingly
     */
    private function _applyProductSelections()
    {
        $selectedIds = $this->getFieldValue('productSelector')->ids();

        $add = array_diff($selectedIds, $this->relatedProductIds);
        $remove = array_diff($this->relatedProductIds, $selectedIds);

        foreach ($add as $id) {
            $product = Product::find()->id($id)->one();

            if ($product) {
                $tags = $product->getFieldValue('permissionTags')->ids();
                array_push($tags, $this->id);
                $product->setFieldValue('permissionTags', $tags);
                Craft::$app->elements->saveElement($product);
            }
        }

        foreach ($remove as $id) {
            $product = Product::find()->id($id)->one();

            if ($product) {
                $tags = $product->getFieldValue('permissionTags')->ids();
                $tags = array_filter($tags, function ($t) {
                    return $t != $this->id;
                });
                $product->setFieldValue('permissionTags', array_values($tags));
                Craft::$app->elements->saveElement($product);
            }
        }
    }
}
