<?php

/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Pixel & Tonic, Inc.
 * @license https://craftcms.github.io/license/
 */

namespace modules\midcitycommerce\records;

use craft\db\ActiveRecord;
use modules\customeraccounts\elements\CustomerAccount;
use yii\db\ActiveQueryInterface;
use modules\midcitycommerce\db\Table;
use modules\midcitycommerce\elements\Order;

/**
 * Line Item record.
 *
 * @property int $id
 * @property string $eclipseOid
 * @property Order $order
 * @property integer $generationId
 * @property integer $invoiceNumber
 * @property integer $billToId
 * @property integer $shipToId
 * @property string $shipToName
 * @property CustomerAccount $customerAccount
 * @property integer $shipBranch
 * @property string $orderedBy
 * @property float $subtotal
 * @property float $totalTax
 * @property float $totalShipping
 * @property float $discount
 * @property float $total
 * @property string $status
 * @property string $shipVia
 * @property string $phoneNumber
 * @property string $emailAddress
 * @property string $writer
 * @property string $poNumber
 * @property string $releaseNumber
 * @property string $salesperson
 * @property string $termsCode
 * @property DateTime $orderDate
 * @property DateTime $orderDate
 * @property DateTime $invoiceDate
 * @property DateTime $shipDate
 * @property DateTime $requiredDate
 * @property string $shipping_street1
 * @property string $shipping_street2
 * @property string $shipping_city
 * @property string $shipping_state
 * @property string $shipping_zip
 * @property string $shipping_country
 * @property string $shippingInstructions
 */
class OrderGeneration extends ActiveRecord
{
    const SETTABLE_FIELDS = [
        'eclipseOid',
        'generationId',
        'invoiceNumber',
        'billToId',
        'shipToId',
        'shipToName',
        'shipBranch',
        'orderedBy',
        'subtotal',
        'totalTax',
        'totalShipping',
        'discount',
        'discountDate',
        'total',
        'status',
        'shipVia',
        'phoneNumber',
        'emailAddress',
        'writer',
        'poNumber',
        'releaseNumber',
        'salesperson',
        'termsCode',
        'orderDate',
        'invoiceDate',
        'invoiceDueDate',
        'paymentDate',
        'balanceDue',
        'shipDate',
        'requiredDate',
        'shipping_street1',
        'shipping_street2',
        'shipping_city',
        'shipping_state',
        'shipping_zip',
        'shipping_country',
        'shippingInstructions',
    ];

    /**
     * @inheritdoc
     */
    public static function tableName(): string
    {
        return Table::ORDER_GENERATIONS;
    }

    /**
     * @return ActiveQueryInterface
     */
    public function getOrder(): ActiveQueryInterface
    {
        return $this->hasOne(Order::class, ['eclipseOid' => 'eclipseOid']);
    }

    /**
     * @return ActiveQueryInterface
     */
    public function getCustomerAccount(): ActiveQueryInterface
    {
        return $this->hasOne(CustomerAccount::class, ['eclipse_id' => 'billToId']);
    }
}
