<?php

namespace modules\midcitycommerce\models;

use craft\base\Model;
use DateTime;
use modules\customapi\elements\Product;
use modules\midcitycommerce\elements\ProductPermissionTag;

/**
 * Product Bulk Edit model
 * @property        ?string $notice
 * @property        ?int[] $permissionTagIds
 * @property-read   ?ProductPermissionTag[] $permissionTags
 * @property        ?string $permissionTagsMethod
 * 
 * @property        string $mcInputRaw
 * @property-read   int[] $mcInputIds
 * @property        int[] $mcSkipped
 * @property        int[] $itemsUpdatedIds
 * @property-read   Product[] $itemsUpdated
 * @property        ?string $uid
 * @property        DateTime $dateCreated
 * @property        DateTime $dateUpdated
 */
class ProductBulkEdit extends Model
{

    /**
     * @var int id
     */
    public $id;

    
    /**
     * @var ?string
     */
    public $notice;

    /**
     * @var ?int[]
     */
    public $permissionTagIds;

    /**
     * @var ?ProductPermissionTag[]
     * @see ProductBulkEdit::setPermissionTags() To set the permission tag items
     * @see ProductBulkEdit::getPermissionTags() To get the permission tag items
     */
    private $_permissionTags;
    
    /**
     * @var ?string
     */
    public $permissionTagsMethod;
    
    /**
     * @var string
     */
    public $mcInputRaw;

    /**
     * @var int[]
     * @see ProductBulkEdit::setMcInputIds() To set the MC Input ids
     * @see ProductBulkEdit::getMcInputIds() To get the MC Input ids
     */
    private $_mcInputIds;

    /**
     * @var int[]
     */
    public $mcSkipped = [];

    /**
     * @var string
     */
    public $itemsUpdatedIds;

    /**
     * @var Product[]
     * @see ProductBulkEdit::setItemsUpdated() To set the updated items
     * @see ProductBulkEdit::getItemsUpdated() To get the updated items
     */
    public $_itemsUpdated;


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


    public function __construct($config = [])
    {
        $permissionTagIds = null;
        if ( isset($config['permissionTagIds']) ) {
            $permissionTagIds = $this->getAsArray($config['permissionTagIds'], true);
        } elseif ( isset($config['permissionTags']) && is_string($config['permissionTags']) ) {
            if ( $permissionTagsArray = json_decode($config['permissionTags']) ) {
                $permissionTagIds = $permissionTagsArray;
            } else {
                $permissionTagIds = $this->getAsArray($config['permissionTags'], true);
            }
        }

        $itemsUpdated = $config['itemsUpdatedIds'] ?? $config['itemsUpdated'];
        if (is_string($itemsUpdated) && $decoded = json_decode($itemsUpdated)) {
            $itemsUpdated = $decoded;
        }

        $data = [
            'id' => $config['id'] ?? null,

            'mcInputRaw' => $this->getAsString($config['mcInputRaw'] ?? $config['mcInput']),
            'mcSkipped' => $this->getAsArray($config['mcSkipped'], true),
            'itemsUpdatedIds' => $this->getAsArray($itemsUpdated, true),

            'notice' => $config['notice'] ?? null,
            'permissionTagIds' => $permissionTagIds,
            'permissionTagsMethod' => $config['permissionTagsMethod'] ?? null,

            'dateCreated' => $config['dateCreated'] ?? null,
            'dateUpdated' => $config['dateUpdated'] ?? null,
            'uid' => $config['uid'] ?? null,
        ];

        parent::__construct($data);
    }

    /**
     * @return  ProductPermissionTag[]
     */
    public function getPermissionTags(): ?array {
        if ($this->_permissionTags === null && $this->permissionTagIds !== null) {

            // set default
            $this->_permissionTags = [];

            // find tags by ids if present
            if ($this->permissionTagIds) {
                $this->_permissionTags = ProductPermissionTag::find()
                    ->id($this->permissionTagIds)
                    ->all();
            }
        }

        return $this->_permissionTags;
    }

    /**
     * @param   array
     */
    public function setPermissionTags(array $certifications) {

        $allTagModals = true;
        $ids = array_map(function($cert) use (&$allTagModals) {
            if ($cert instanceof ProductPermissionTag) return $cert->id;
            $allTagModals = false;
            if (is_int($cert)) return $cert;
        }, $certifications);

        $this->permissionTagIds = $ids;

        if ($allTagModals) {
            $this->_permissionTags = $certifications;
        } else {
            $this->_permissionTags = null;
        }

    }

    /**
     * @return int[]
     */
    public function getMcInputIds(): array {
        $string = str_replace(" ", "", $this->mcInputRaw);
        $array = explode(",", $string);
        $intValues = array_values(array_map(fn($id) => intval($id), $array));

        return $intValues;
    }

    /**
     * @param   array   $value
     */
    public function setMcInputIds(array $value) {
        $intValues = array_values(array_map(fn($id) => intval($id), $value));
        $string = join(", ", $intValues);
        $this->mcInputRaw = $value;
    }

    /**
     * @return  Product[]
     */
    public function getItemsUpdated(): array {
        if ($this->_itemsUpdated === null) {

            // set default
            $this->_itemsUpdated = [];

            // find products by ids if present
            if ($this->itemsUpdatedIds) {
                $this->_itemsUpdated = Product::find()
                    ->id($this->itemsUpdatedIds)
                    ->select(['id', 'title', 'productId'])
                    ->orderBy('productId')
                    ->asArray()
                    ->all();
            }
        }

        return $this->_itemsUpdated;
    }

    /**
     * @param   Product[]
     */
    public function setItemsUpdated(array $products) {

        $this->_itemsUpdated = $products;

        $this->itemsUpdatedIds = array_map(fn($prod) => $prod->id, $products);

    }

    /**
     * standardize as string
     * @param   array|string    $val
     * @return  string
     */
    private function getAsString(array|string $val): string {

        if (is_string($val)) return $val;
        if (is_array($val)) return join(', ', $val);

        return '';

    }

    /**
     * standardize as array
     * @param   array|string    $val
     * @return  array
     */
    private function getAsArray(array|string $val, bool $forceInt = false): array {

        if (is_array($val)) return $val;
        if (is_string($val)) {
            $values = explode( ',', str_replace(' ', '', $val) );

            if (!$forceInt) return $values;

            // force all values to be integers - skip any that do not conform
            $return = [];
            foreach($values as $val) {
                $int = intval($val);
                if ($int) $return[] = $int;
            }
            return $return;
        }

        return [];
    }

}
