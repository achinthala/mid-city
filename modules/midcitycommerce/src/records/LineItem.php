<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace modules\midcitycommerce\records;

use craft\db\ActiveRecord;
use craft\elements\Entry;
use yii\db\ActiveQueryInterface;
use modules\midcitycommerce\db\Table;
use modules\midcitycommerce\elements\Order;

/**
 * Line Item record.
 *
 * @property int $id
 * @property Order $order
 * @property int $orderId
 * @property int $eclipseOid
 * @property int $generationId
 * @property int $lineId
 * @property ?int $itemId
 * @property int $productId
 * @property string $modelNumber
 * @property string $description
 * @property string $unit
 * @property string $unitQty
 * @property float $price
 * @property int $qty
 * @property int $qtyShipped
 * @property float $total
 * @property string $note
 * @property boolean $isOpen
 * @property string[]|null $serialNumbers
 */
class LineItem extends ActiveRecord
{
    /**
     * @inheritdoc
     */
    public static function tableName(): string
    {
        return Table::LINEITEMS;
    }

    /**
     * @return ActiveQueryInterface
     */
    public function getOrder(): ActiveQueryInterface
    {
        return $this->hasOne(Order::class, ['id' => 'orderId']);
    }

    /**
     * @return ActiveQueryInterface
     */
    public function getItem(): ActiveQueryInterface
    {
        return $this->hasOne(Entry::class, ['id' => 'itemId']);
    }

    /**
     * @return string[]|null
     */
    public function getSerialNumbers(): ?array
    {
        $normalized = \modules\midcitycommerce\models\LineItem::normalizeSerialNumbers(
            $this->getAttribute('serialNumbers')
        );

        return $normalized === [] ? null : $normalized;
    }

    /**
     * @param string[]|string|null $value
     */
    public function setSerialNumbers($value): void
    {
        $normalized = \modules\midcitycommerce\models\LineItem::normalizeSerialNumbers($value ?? []);

        $this->setAttribute('serialNumbers', $normalized === [] ? null : $normalized);
    }
}
