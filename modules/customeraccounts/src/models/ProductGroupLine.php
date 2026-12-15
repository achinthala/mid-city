<?php

namespace modules\customeraccounts\models;

use craft\base\Model;
use modules\customapi\elements\Product;
use modules\customapi\services\ProductsService;
use modules\customeraccounts\elements\ProductGroup;

/**
 * Product Group Line model representing a product line in a product group
 *
 * @property ProductGroup $group
 * @property Product $item
 * @property-read ?array $product (product resource)
 * @property-read array $uomArray (uom block from product pricing units)
 */
class ProductGroupLine extends Model
{
    /**
     * @var int|null ID
     */
    public $id;

    /**
     * @var int groupId (used for ProductGroup $group)
     */
    public $groupId;

    /**
     * @var int itemId (used for Product $product)
     */
    public $itemId;

    /**
     * @var int productId
     */
    public $productId;
    
    /**
     * @var int Quantity
     */
    public $qty;

    /**
     * @var string unit
     */
    public $unit;

    /**
     * @var int position
     */
    public $position;

    /**
     * @var ProductGroup group
     */
    private $_group;

    /**
     * @var Product item
     */
    private $_item;

    /**
     * @var array productResource  the product resource for the item in the line
     */
    private $_productResource;

    /**
     * @var array uomArray  the uom pricing block from the product entry pricing units field
     */
    private $_uomArray;


    /**
     * @inheritDoc
     */
    public function init(): void
    {
        parent::init();
    }

    /**
     * @return ProductGroup|null
     */
    public function getProductGroup(): ?ProductGroup
    {
        if (null === $this->_group && (bool)$this->groupId) {
            $this->_group = ProductGroup::find()
                ->id($this->groupId)
                ->one();
        }

        return $this->_group;
    }

    /**
     * @param ProductGroup $group
     */
    public function setProductGroup(ProductGroup $group)
    {
        $this->groupId = $group?->id;
        $this->_group = $group;
    }

    /**
     * @return Product|null
     */
    public function getItem(): ?Product
    {
        if (null === $this->_item && ( $this->itemId || $this->productId ) ) {

            if ($this->itemId) {
                $this->_item = Product::find()
                    ->status(null)
                    ->id($this->itemId)
                    ->one();
            }

            // item didn't work - try by product ID
            if (!$this->_item && $this->productId) {
                $this->_item = Product::find()
                    ->status(null)
                    ->productId($this->productId)
                    ->one();
            }
            
            // update itemId and productId if out of sync. Make sure to keep productId if item is not found.
            if ($this->_item) {
                $this->itemId = $this->_item->id;
                $this->productId = $this->_item->productId;
            } else {
                $this->itemId = null;
            }

        }

        return $this->_item;
    }

    /**
     * @param Product $item
     */
    public function setItem(Product $item)
    {
        $this->itemId = $item?->id;
        $this->productId = $item?->productId;
        $this->_item = $item;
    }


    /**
     * @param $item
     */
    public function loadProductResource()
    {
        if ($this->item) {
            $ps = new ProductsService();
            $this->_productResource = $ps->productsResource([$this->item])[0];
        }

    }

    public function getProduct(): ?array {
        if (!$this->_productResource) {
            $this->loadProductResource();
        }
        
        return $this->_productResource;
    }

    public function getUomArray() {
        if (!$this->_uomArray || empty($this->_uomArray['um']) || $this->_uomArray['um'] != $this->unit) {
            $this->_uomArray = Product::getUomByName($this->item, $this->unit);
        }

        return $this->_uomArray;
    }

    /**
     * Validate quantities in reference to product increment constraints. Returns false if invalid, and updates the qty accordingly
     * @return bool
     */
    public function validateQty(): bool {
        $uom = $this->uomArray;

        if (empty($uom['increment']) || $uom['increment'] == 1) return true;
        if ($this->qty % $uom['increment'] == 0) return true;


        // Quantity is invalid! Match increment
        $this->qty += ($uom['increment'] - $this->qty % $uom['increment']);
        return false;
    }
}
