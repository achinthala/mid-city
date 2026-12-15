<?php

namespace modules\midcitycommerce\models;

use Craft;
use craft\base\Model;
use craft\elements\Entry;
use modules\midcitycommerce\elements\Order;
use modules\customapi\CustomApiModule;
use modules\customapi\elements\Product;
use modules\customapi\services\ProductsService;
use spacecatninja\imagerx\services\ImagerService;

/**
 * Line Item model representing a line item on an order.
 *
 * @property Order $order
 * @property OrderGeneration $generation
 * @property ?array $product
 * @property float $price
 * @property-read float $unitPrice the price for a single unit : price / unitQty
 * @property-read Product $item - the product attached to this line item
 * @property-read object $product - formatted product information
 */
class LineItem extends Model
{
    /**
     * @var int|null ID
     */
    public $id;
    /**
     * @var string Description
     */
    public $description;

    /**
     * @var float Price is the original unit price of the product
     */
    public $price = 0;

    /**
     * @var int Quantity
     */
    public $qty;

    /**
     * @var int Quantity
     */
    public $qtyShipped;

    /**
     * @var string Note
     */
    public $note;

    /**
     * @var ?int Craft Product ID
     */
    public $itemId;

    /**
     * @var int Eclipse Product ID
     */
    public $productId;

    /**
     * @var int Order ID
     */
    public $orderId;

    /**
     * @var string Eclipse Order ID
     */
    public $eclipseOid;

    /**
     * @var int Generation Id
     */
    public $generationId;

    /**
     * @var int line Id
     */
    public $lineId;

    /**
     * @var string Model Number
     */
    public $modelNumber;

    /**
     * @var string Unit ('ea')
     */
    public $unit;

    /**
     * @var float Unit Quantity
     */
    public $unitQty;

    /**
     * @var boolean isOpen
     */
    public $isOpen;

    /**
     * @var string[] Equipment serial numbers for this line / generation.
     */
    public $serialNumbers = [];

    /**
     * @var array Product (formatted as product resource)
     */
    public $product;

    /**
     * @var DateTime|null
     */
    public $dateCreated;

    /**
     * @var DateTime|null
     */
    public $dateUpdated;

    /**
     * @var Order Order
     */
    private $_order;

    /**
     * @var OrderGeneration generation
     */
    private $_generation;


    /**
     * @var Entry Item (Product)
     */
    private $_item;



    /**
     * @inheritDoc
     */
    public function init(): void
    {
        parent::init();
        $this->setSerialNumbers($this->serialNumbers);
    }

    /**
     * @param mixed $value JSON string or string[] from DB / Eclipse.
     */
    public function setSerialNumbers(mixed $value): void
    {
        $this->serialNumbers = self::normalizeSerialNumbers($value ?? []);
    }

    /**
     * @param mixed $value JSON string or string[] from DB / Eclipse.
     * @return string[]
     */
    public static function normalizeSerialNumbers(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($value)) {
            return [];
        }

        $serials = [];
        foreach ($value as $serial) {
            if (is_string($serial)) {
                $normalized = trim($serial);
            } elseif (is_array($serial)) {
                $normalized = trim((string)($serial['serialNumber'] ?? ''));
            } elseif (is_object($serial)) {
                $normalized = trim((string)($serial->serialNumber ?? ''));
            } else {
                continue;
            }

            if ($normalized !== '') {
                $serials[] = $normalized;
            }
        }

        return array_values(array_unique($serials));
    }

    /**
     * @return Order|null
     */
    public function getOrder(): ?Order
    {
        if (null === $this->_order && (bool)$this->orderId) {
            $this->_order = Order::find()
                ->id($this->orderId)
                ->one();
        }

        return $this->_order;
    }

    /**
     * @param Order $order
     */
    public function setOrder(Order $order)
    {
        $this->orderId = $order?->id;
        $this->_order = $order;

        if ($order->eclipseOid) {
            $this->eclipseOid = $order->eclipseOid;
        }
    }

    /**
     * @return OrderGeneration|null
     */
    public function getGeneration(): ?OrderGeneration
    {
        if (null === $this->_generation && (bool)$this->eclipseOid) {
            $this->_generation = OrderGeneration::find()
                ->eclipseOid($this->eclipseOid)
                ->generationId($this->generationId)
                ->one();
        }

        return $this->_generation;
    }

    /**
     * @param OrderGeneration $generation
     */
    public function setGeneration(OrderGeneration $generation)
    {
        $this->generationId = $generation?->generationId;
        $this->_generation = $generation;
    }

    /**
     * @return string
     */
    public function getItem(): ?Product
    {
        if (null === $this->_item && (bool)$this->itemId) {
            $this->_item = Product::find()
                ->id($this->itemId)
                ->status(null)
                ->one();
        }
        return $this->_item;
    }

    /**
     * @param $item
     */
    public function setItem(Entry $item)
    {
        if ( $item !== null ) {
            $this->itemId = $item->id;
            $this->_item = $item;
            $this->productId = $item->productId;
        } else {
            $this->itemId = null;
            $this->_item = null;
            $this->productId = null;
        }
    }


    // /**
    //  * @return string
    //  */
    // public function getDescription(): string
    // {
    //     if ((bool)$this->_item) {
    //         return $this->_item->title;
    //     } else {
    //         return '';
    //     }
    // }

    /**
     * @return float
     */
    public function getUnitPrice(): float
    {
        return $this->price / ($this->unitQty ?? 1);
    }

    /**
     * @return float
     */
    public function getTotal(): float
    {
        $price = is_numeric($this->price) ? $this->price : 0;
        return $this->qtyShipped * $price;
    }

    /**
     * @return float
     */
    public function setTotal(): ?bool
    {
        return false;
    }


    public function populateFromItem(Product $item) {
        $this->description = $item->displayTitle;
        $this->modelNumber = $item->modelNumber ?? '';
    }


    /**
     * @param $item
     */
    public function loadProductResource()
    {
        if ($this->item) {
            $ps = CustomApiModule::getInstance()->products;
            $this->product = $ps->productsResource([$this->item])[0];
        } else {
            $this->product = $this->_getProductResourceWithoutItem();
        }

    }

    
    /**
     * 
     */
    private function _getProductResourceWithoutItem(): array {
        // **NOTE** This should be kept in sync with the ProductService->productsResource method

        $ps = new ProductsService();
        $image = $ps->defaultProductImage;
    
        if ($image) {
            $imgr = new ImagerService();

            $sizes = [
                '300' => $imgr->transformImage($image, ['width' => 300])->url,
                // '900' => $imgr->transformImage($image, ['width' => 900])->url,
            ];

            $srcset = join(", ", array_map(
                function ($key) use ($sizes) {
                    $url = $sizes[$key];
                    return "$url $key" . "w";
                },
                array_keys($sizes)
            ));
        }

        return [
            'id' => null,
            'title' => $this->description,
            'url' => null,
            'description' => null,
            'product_id' => $this->productId,
            'model_number' => $this->modelNumber,
            'permission_tags' => [],
            'image' => $image ? [
                'src' => $sizes['300'],
                'srcset' => $srcset,
                'alt' => $image->alt,
            ] : null,
            'uoms' => [
                [
                    'label' => $this->unit,
                    'value' => [
                        'um' => $this->unit,
                        'qty' => $this->unitQty,
                        // todo add price multiplier?
                    ]
                ]
            ]
        ];
        
    }

}
