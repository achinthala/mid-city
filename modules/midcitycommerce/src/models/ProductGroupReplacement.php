<?php

namespace modules\midcitycommerce\models;

use craft\base\Model;
use craft\elements\User;
use DateTime;
use modules\customapi\elements\Product;
use modules\customeraccounts\elements\ProductGroup;
use modules\midcitycommerce\records\ProductGroupReplacementItem;
use yii\helpers\ArrayHelper;

/**
 * Product Bulk Edit model
 * @property        int $originalItemId
 * @property        int $newItemId
 * @property-read   Product $originalProduct
 * @property-read   Product $newProduct
 * @property        int $itemsUpdated
 * @property        ProductGroupReplacementItem[] $replacementItems
 * @property        bool $emailSent
 * @property        ?string $emailBody
 * @property        bool $reverted
 * @property        ?string $uid
 * @property        DateTime $dateCreated
 * @property        DateTime $dateUpdated
 */
class ProductGroupReplacement extends Model
{
    /**
     * @var int id
     */
    public $id;

    /**
     * @var int
     */
    public $originalItemId;

    /**
     * @var int
     */
    public $newItemId;

    /**
     * @var int
     */
    public $itemsUpdated;


    /**
     * @var DateTime|null
     */
    public $dateCreated;

    /**
     * @var DateTime|null
     */
    public $dateUpdated;

    /**
     * @var ?string uid
     */
    public $uid;

    /**
     * @var bool
     */
    public $emailSent;

    /**
     * @var ?string
     */
    public $emailBody;

    /**
     * @var bool
     */
    public $reverted;

    /**
     * @var Product|null
     * @see ProductGroupReplacement::setOriginalProduct() To set the original product item
     * @see ProductGroupReplacement::getOriginalProduct() To get the original product item
     */
    private $_originalProduct;

    /**
     * @var Product|null
     * @see ProductGroupReplacement::setNewProduct() To set the new product item
     * @see ProductGroupReplacement::getNewProduct() To get the new product item
     */
    private $_newProduct;



    /**
     * @var ProductGroupReplacementItem[]
     * @see ProductGroupReplacement::setReplacementItems() To set the replacement items
     * @see ProductGroupReplacement::getReplacementItems() To get the replacement items
     * ---
     * ```php
     * foreach ($replacement->replacementItems as $item) {
     * echo $item->id;
     * }
     * ```
     * ```twig
     * {% for item in replacement.replacementItems %}
     * {{ item.id }}
     * {% endfor %}
     * ```
     */
    private $_replacementItems;



    public function __construct($config = [])
    {
        $this->reverted = $config['reverted'] ?? false;
        $this->emailSent = $config['emailSent'] ?? false;
        $this->emailBody = $config['emailBody'] ?? null;

        parent::__construct($config);
    }

    /**
     * @return Product|null
     */
    public function getOriginalProduct()
    {
        if (!$this->_originalProduct && !!$this->originalItemId) {
            $this->_originalProduct = Product::find()->id($this->originalItemId)->one();
        }

        return $this->_originalProduct;
    }

    /**
     * @param Product $product
     */
    public function setOriginalProduct(Product $product)
    {
        $this->_originalProduct = $product;
        $this->originalItemId = $product->id;
    }

    /**
     * @return Product
     */
    public function getNewProduct()
    {
        if (!$this->_newProduct && $this->newItemId) {
            $this->_newProduct = Product::find()->id($this->newItemId)->one();
        }

        return $this->_newProduct;
    }

    /**
     * @param Product $product
     */
    public function setNewProduct(Product $product)
    {
        $this->_newProduct = $product;
        $this->newItemId = $product->id;
    }


    /**
     * @return ProductGroupReplacementItem[]
     */
    public function getReplacementItems()
    {
        if (!$this->_replacementItems) {
            // Load all replacement items and eager-load the first-level AR relation.
            $this->_replacementItems = ProductGroupReplacementItem::find()
                ->where(['replacementId' => $this->id])
                ->with(['productGroupLine'])
                ->all();

            // Batch-load ProductGroup elements and attach them to loaded lines.
            $groupIds = [];
            foreach ($this->_replacementItems as $item) {
                $line = $item->productGroupLine;
                if ($line?->groupId) {
                    $groupIds[] = $line->groupId;
                }
            }

            $groupIds = array_values(array_unique($groupIds));
            $groupsById = [];
            $ownersById = [];

            if ($groupIds) {
                $groupsById = ArrayHelper::index(
                    ProductGroup::find()->id($groupIds)->all(),
                    'id'
                );

                // add owners to groups
                $ownerIds = array_filter(array_map(fn($group) => $group->ownerId, $groupsById));
                $ownerIds = array_values(array_unique($ownerIds));

                if ($ownerIds) {
                    $ownersById = ArrayHelper::index(
                        User::find()->id($ownerIds)->all(),
                        'id'
                    );
                }
            }

            // Always call populateRelation('group') on every line so Yii's
            // lazy-load path (getGroup()) is never triggered. getGroup() uses
            // hasOne(ProductGroup::class) which is incompatible with Craft's
            // ElementQuery and throws an UnknownPropertyException on primaryModel.
            foreach ($this->_replacementItems as $item) {
                $line = $item->productGroupLine;
                if (!$line) continue;

                $group = $line->groupId ? ($groupsById[$line->groupId] ?? null) : null;
                $line->populateRelation('group', $group);

                if ($group) {
                    $ownerId = $group->ownerId ?? null;
                    if ($ownerId && isset($ownersById[$ownerId])) {
                        $group->owner = $ownersById[$ownerId];
                    }
                }
            }
        }

        return $this->_replacementItems;
    }

    /**
     * @param ProductGroupReplacementItem[] $items
     */
    public function setReplacementItems(array $items)
    {
        $this->_replacementItems = $items;
    }
}
