<?php

namespace modules\midcitycommerce\models;

use Carbon\Carbon;
use craft\base\Model;
use craft\elements\db\ElementQueryInterface;
use DateTime;
use modules\midcitycommerce\elements\Order;
use modules\customeraccounts\elements\CustomerAccount;
use modules\midcitycommerce\CommerceModule;
use modules\midcitycommerce\elements\db\OrderGenerationQuery;
use modules\midcitycommerce\elements\OrderStatus;
use yii\db\QueryInterface;

/**
 * Order Generation model representing a generation on an order.
 *
 * @property Order $order
 * @property CustomerAccount $customerAccount
 * @property LineItem[] $lineItems
 * @property-read   string  $orderType
 * @property-read   float   $total
 * @property-read   object  $shippingAddress
 * @property-read   string  $orderStatusName
 * @property-read   string  $orderStatusSearchName
 * @property-read   string  $orderStatusStyle
 * @property-read   string  $refNumber
 * @property-read   string  $refNumberStandardized
 * @property-read   string  $invoiceURL
 * @property-read   string  $terms
 * @property-read   bool  $discountIsAvailable
 */
class OrderGeneration extends Model
{

    /**** ORDER STATUSES ****/
    const STATUS_PENDING = 'pending';
    const STATUS_CANCELLED = 'cancelled';
    const STATUS_VERIFIED = 'verified';
    const STATUS_PAID = 'paid';
    const STATUS_SHIPPED = 'shipped';
    const STATUS_COMPLETE = 'complete';
    const STATUS_STYLES = [
        'Bid' => 'pending',
        'Cancelled' => 'error',
        'Complete' => 'success',
        'Invoiced' => 'pending',
        'Open Order' => 'pending',
    ];
    /************************/


    /***** TERMS CODES ******/
    // TODO - set up import for these terms codes / descriptions
    const TERMS_CODES = [
        'PROX2%10N11' => 'PROX 2% 10TH NET 11TH', 'COD/$ ORDERS' => 'COD MONEY ORDER ONLY', '3RDPROXNET' => '3RD PROX, NET EOM', 'PROPOWER' => 'PRO-POWER', 'SPECIALTEST' => 'SPECIAL TEST TERMS', '2NDPROX1%' => '1% 2ND 10TH PROX', 'NET20' => 'NET 20 DAYS', 'NET180' => 'NET 180 DAYS', '2%45N46' => '2% 45 DAYS NET 46 DAYS', '2%30N31' => '2% 30 DAYS NET 31 DAYS', 'PROX2%10N25' => 'PROX 2% 10TH NET 25TH', '2%60N61' => '2% 60 DAYS NET 61 DAYS', '2%120N121' => '2% 120 DAYS NET 121 DAYS', '2%40N41' => '2% 40 DAYS NET 41 DAYS', '2%90N91' => '2% 90 DAYS NET 91 DAYS', '4%10' => '4% 10 DAYS', '2%15N30' => '2% 15 DAYS NET 30 DAYS', '2%30N45' => '2% 30 DAYS NET 45 DAYS', 'NET90' => 'NET 90 DAYS', '2%45N60' => '2% 45 DAYS NET 60 DAYS', 'TEST.DISC.TA' => 'TEST DISCOUNT TABLE', 'ECL.TEST' => 'Eclipse Test', 'GOSHEPH' => 'GOSHEN P&H SPECIAL', 'NET390' => 'NET 390 DAYS', '1%20TH' => '1% 20th, NET 21st', 'PROXNEOM' => 'NET EOM PROX', '2%25TH' => '2% 25TH, NET 26TH', '2%30N60' => '2% 30 DAYS NET 60 DAYS', 'PROX2%15NEOM' => 'PROX 2% 15TH NET E.O.M.', 'PROX2%NOSC' => 'PROX 2% 10TH NO SERV CHGE', 'PROXEOM' => 'PROX END OF MONTH NO DISC', 'PROX5%10N30' => 'PROX 5% 10TH NET 30TH', 'NET30TH' => 'NET 30TH OF NEXT MONTH', '5%10N30' => '5% 10 DAYS NET 30 DAYS', '4%20TH' => '4% 20TH, NET 21ST', '3%30N31' => '3% 30 DAYS NET 31 DAYS', 'PROX3%10N25' => 'PROX 3% 10TH NET 25TH', '2NDPROX' => '2% 2ND PROX NET 2ND PROX', 'NET35' => 'NET 35 DAYS', 'PROX2NEOMSC' => 'PROX 2% 1OTH,NET EOM SPEC', 'TEST.AP' => 'TEST FOR A/P TERMS', 'NET70' => 'NET 70 DAYS', 'PROXN20' => 'NET 20TH PROX', 'PROXN7' => 'NET 7TH PROX', 'NET300' => 'NET 300 DAYS', 'PROX3%20N21' => 'PROX 3% 20TH NET 21ST', 'SPLIT2' => 'SPLIT 2 PAYMENTS MONTHLY', 'SPLIT12' => 'SPLIT TERMS 12 MONTHLY', 'SPLIT9' => 'SPLIT 9 PAYMENTS MONTHLY', '2%35N45' => '2% 35 DAYS NET 45 DAYS', '6THPROXNET' => '6th Prox, Net 10th', '4%90N91' => '4% 90 DAYS NET 91 DAYS', 'PROX2%10NEOM' => 'PROX 2% 10TH NET E.O.M.', '4%45N46' => '4% 45 DAYS NET 46 DAYS', '4%60N61' => '4% 60 DAYS NET 61 DAYS', 'COD+2%' => 'C.O.D. (2%)', 'NEW' => 'SPLIT3', 'NET15' => 'NET 15 DAYS', '2NDPROXNDSC' => 'NET 2ND PROX NO DISCOUNT', 'NET6' => 'NET 6 DAYS', '5X30' => 'SPECIAL 30,60,90,120,150', 'FLOOR6MOS' => 'FLOOR PLAN NET 6 MONTHS', 'SPLIT3' => '30,60,90 DAYS', 'SPLIT6090120' => '60,90,120 DAY', 'NET210' => 'NET 210 DAYS', 'NET420' => 'NET 420 DAYS', '1.5% 20TH' => '1.5% 20th Net 21st', 'NET365' => 'NET 365 DAYS', 'NET30' => 'NET 30 DAYS', 'NET30NOSC' => 'NET 30 DAYS NO SERV CHARG', '2%1ST/15TH' => '2% 1st or 15th', 'PROX3%20NEOM' => 'PROX 3% 20TH NET EOM', 'PROXN15' => 'NET 15TH PROX', 'DEPOSIT' => 'VENDOR DEPOSIT', 'NET7' => 'NET  7 DAYS', '1%10N15' => '1% 10 DAYS NET 15 DAYS', '5%60N61' => '5% 60 DAYS NET 61 DAYS', 'CREDCARD' => 'CREDIT CARD', 'NET120' => 'NET 120 DAYS', '5%15N30' => '5% 15 DAYS NET 30 DAYS', 'VAR3.5%' => '3.5% 1-15 16-31', 'VAR3%' => '3% 1-15 16-31', 'NET330' => 'NET 330 DAYS', '3%20TH' => '3% 20TH, NET 21ST', '4%30N60' => '4% 30 DAYS NET 60 DAYS', 'SPLIT4' => 'SPLIT TERMS 4 MONTLY', '1%10N30' => '1% 10 DAYS NET 30 DAYS', 'NET240' => 'NET 240 DAYS', '3.5%10' => '3.5% 10 DAYS', '3.8%15N16' => '3.8% 15 DAYS NET 16 DAYS', 'FLOORPLAN' => '12 MTH FLOOR PLAN', 'NET10' => 'NET 10 DAYS', 'PREPAY' => 'MUST PREPAY BEFORE SHIPS', 'PROX2%10N15' => 'PROX 2% 10TH NET 15TH', 'PROX1.5%10N2' => 'PROX 1.5% 10TH NET 25TH', 'NET45' => 'NET 45 DAYS', 'SPLIT5' => '30,60,90,120,150 DAYS', '2%25N30' => '2% 25 DAYS NET 30 DAYS', '2%10N15' => '2% 10 DAYS NET 15 DAYS', '2%50N55' => '2% 50 DAYS NET 55 DAYS', 'FLOOR4MOS' => 'FLOOR PLAN NET 4 MONTHS', 'RINNAI TERMS' => 'RINNAI TERMS', '1.5%15N16' => '1.5% 15 DAYS NET 16 DAYS', 'SPLIT360' => '30,60....360DAYS', '1.5%30N45' => '1.5% 30 DAYS NET 45 DAYS', '1.5%15N30' => '1.5% 15 DAYS NET 30 DAYS', 'NET450' => 'NET 450 DAYS', '2%20N60' => '2% 20 DAYS NET 60 DAYS', 'SPLIT15' => 'SPLIT TERMS 15 MONTHLY', '2%10THN30TH' => '2% 10th Net 30th', '.75%7N15' => '.75% 7 DAYS NET 15 DAYS', '1/2%15N30' => '1/2% 15 DAYS NET 30 DAYS', 'DISPUTED' => 'DISPUTED INVOICE', '2%90' => '2% 90 DAYS', '4%15' => '4% 15 DAYS', 'COD' => 'C.O.D.', '2%25N45' => '2% 25 DAYS NET 45 DAYS', '2%10N30' => '2% 10 DAYS NET 30 DAYS', 'PROX1%15NEOM' => 'PROX 1% 15TH NET EOM', 'EMPLOYEE' => 'MID-CITY EMPLOYEE TERMS', 'NET150' => 'NET 150 DAYS', 'SPX_JPMORGAN' => 'WEIL-MCLAIN DISCOUNTED AP', '2%20TH' => '2% 20TH, NET 21ST', 'NET25TH' => 'NET 25TH OF NEXT MONTH', 'NETEOM' => 'NET END OF MONTH', 'NET25' => 'NET 25 DAYS', 'SPLIT6' => 'Split 6 PAYMENTS MONTHLY', '10%10N11' => '10% 10 DAYS NET 11 DAYS', '2%55N61' => '2% 55 DAYS NET 61 DAYS', '3%10N15' => '3% 10 DAYS NET 15 DAYS', '7%60N61' => '7% 60 DAYS NET 61 DAYS', 'NET60' => 'NET 60 DAYS', 'FLOOR3MOS' => 'FLOOR PLAN NET 3 MONTHS', 'PROXN10' => 'NET 10TH PROX', '2.25%10N11' => '2.25% 10 DAYS NET 11 DAYS', '2.25%30N31' => '2.25% 30 DAYS NET 31 DAYS', '1%120N121' => '1% 120 DAYS NET 121 DAYS', 'NET360' => 'NET 360 DAYS', 'PROX1%10N11' => 'PROX 1% 10TH NET 11TH', '3%15NEOM' => '3% 15 DAYS NET E.O.M.', '3%10N30' => '3% 10 DAYS NET 30 DAYS', '1%30N31' => '1% 30 DAYS NET 31 DAYS', '1%45N46' => '1% 45 DAYS NET 46 DAYS', '1%60N61' => '1% 60 DAYS NET 61 DAYS', 'CMD' => 'CON MAN DESIGN .8190', 'NET' => 'NET DUE UPON INVOICE', '2%10N45' => '2% 10 DAYS NET 45 DAYS', '1%15N30' => '1% 15 DAYS NET 30 DAYS', 'PROX1%10NEOM' => 'PROX 1% 10TH NET E.O.M.', '2.5%15N16' => '2.5% 15 DAYS NET 16 DAYS', '4THPROXNET' => '4th Prox, Net EOM', 'PROX2%6NEOM' => 'PROX 2% 6TH NET E.O.M.', 'STANDLEY' => '', '8%30N31' => '8% 30 DAYS NET 31 DAYS', '1%20N21' => '1% 20 DAYS NET 21 DAYS', '2.5%30N31' => '2.5% 30 DAYS NET 31 DAYS', 'COD+1%' => 'C.O.D. (1%)', 'NET270' => 'NET 270 DAYS', 'NET1ST/15TH' => 'NET 1ST OR 15TH', '1%1ST/15TH' => '1% 1ST OR 15TH', '.5%10THN25' => '.5% 10th NET 25TH', 'MID-CITYNSC' => 'MID-CITY EMPLOYEE NSC', '1%10N20DAYS' => '1% 10 DAYS NET 20 DAYS'
    ];
    /************************/


    /**
     * @var int id
     */
    public $id;

    /**
     * @var string eclipseOid
     */
    public $eclipseOid;

    /**
     * @var int generationId
     */
    public $generationId;

    /**
     * @var integer invoiceNumber
     */
    public $invoiceNumber;

    /**
     * @var integer billToId
     */
    public $billToId;

    /**
     * @var integer shipToId
     */
    public $shipToId;

    /**
     * @var string shipToName
     */
    public $shipToName;

    /**
     * @var integer shipBranch
     */
    public $shipBranch;

    /**
     * @var string orderedBy
     */
    public $orderedBy;

    /**
     * @var float subtotal
     */
    public $subtotal;

    /**
     * @var float totalTax
     */
    public $totalTax;

    /**
     * @var float totalShipping
     */
    public $totalShipping;

    /**
     * @var float discount
     */
    public $discount;

    /**
     * @var DateTime discountDate
     */
    public $discountDate;

    /**
     * @var string status
     */
    public $status;

    /**
     * @var string shipVia
     */
    public $shipVia;

    /**
     * @var string phoneNumber
     */
    public $phoneNumber;

    /**
     * @var string emailAddress
     */
    public $emailAddress;

    /**
     * @var string writer
     */
    public $writer;

    /**
     * @var string poNumber
     */
    public $poNumber;

    /**
     * @var string releaseNumber
     */
    public $releaseNumber;

    /**
     * @var string salesperson
     */
    public $salesperson;

    /**
     * @var string termsCode
     */
    public $termsCode;

    /**
     * @var DateTime orderDate
     */
    public $orderDate;

    /**
     * @var DateTime|null invoiceDate
     */
    public $invoiceDate;

    /**
     * @var DateTime|null invoiceDueDate
     */
    public $invoiceDueDate;

    /**
     * @var DateTime|null paymentDate
     */
    public $paymentDate;

    /**
     * @var flat|null balanceDue
     */
    public $balanceDue;

    /**
     * @var DateTime|null shipDate
     */
    public $shipDate;

    /**
     * @var DateTime|null requiredDate
     */
    public $requiredDate;

    /**
     * @var string shipping_street1
     */
    public $shipping_street1;

    /**
     * @var string shipping_street2
     */
    public $shipping_street2;

    /**
     * @var string shipping_city
     */
    public $shipping_city;

    /**
     * @var string shipping_state
     */
    public $shipping_state;

    /**
     * @var string shipping_zip
     */
    public $shipping_zip;

    /**
     * @var string shipping_country
     */
    public $shipping_country;

    /**
     * @var string shippingInstructions
     */
    public $shippingInstructions;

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
     * @var OrderStatus OrderStatus
     */
    private $_orderStatus;


    /**
     * @var CustomerAccount Customer Account
     */
    private $_customerAccount;


    /**
     * @var LineItem[]
     * @see OrderGeneration::setLineItems() To set the generation line items
     * @see OrderGeneration::getLineItems() To get the generation line items
     * ---
     * ```php
     * foreach ($generation->getLineItems() as $lineItem) {
     * echo $lineItem->description';
     * }
     * ```
     * ```twig
     * {% for lineItem in generation.lineItems %}
     * {{ lineItem.description }}
     * {% endfor %}
     * ```
     */
    private $_lineItems;




    public function __construct($config = [])
    {

        // filter out acceptable properties

        if (isset($config['orderDate'])) {
            $config['orderDate'] = Carbon::parse($config['orderDate']);
        }
        if (isset($config['invoiceDate'])) {
            $config['invoiceDate'] = Carbon::parse($config['invoiceDate']);
        }
        if (isset($config['invoiceDueDate'])) {
            $config['invoiceDueDate'] = Carbon::parse($config['invoiceDueDate']);
        }
        if (isset($config['paymentDate'])) {
            $config['paymentDate'] = Carbon::parse($config['paymentDate']);
        }
        if (isset($config['discountDate'])) {
            $config['discountDate'] = Carbon::parse($config['discountDate']);
        }
        if (isset($config['shipDate'])) {
            $config['shipDate'] = Carbon::parse($config['shipDate']);
        }
        if (isset($config['requiredDate'])) {
            $config['requiredDate'] = Carbon::parse($config['requiredDate']);
        }

        // date('Y-m-d H:i:s', strtotime())

        $data = [
            'id' => $config['id'] ?? null,
            'eclipseOid' => $config['eclipseOid'] ?? null,
            'generationId' => $config['generationId'] ?? null,
            'invoiceNumber' => $config['invoiceNumber'] ?? null,
            'billToId' => $config['billToId'] ?? null,
            'shipToId' => $config['shipToId'] ?? null,
            'shipToName' => $config['shipToName'] ?? null, //TODO change to "shippingName"? Check eclipse order response
            'shipBranch' => $config['shipBranch'] ?? null,
            'orderedBy' => $config['orderedBy'] ?? $config['orderedByName'] ?? null,
            'subtotal' => $config['subtotal'] ?? 0,
            'totalTax' => $config['totalTax'] ?? 0,
            'totalShipping' => $config['totalShipping'] ?? 0,
            'discount' => $config['discount'] ?? 0,
            'discountDate' => $config['discountDate'] ?? null,
            'status' => $config['status'] ?? null,
            'shipVia' => $config['shipVia'] ?? null,
            'phoneNumber' => $config['phoneNumber'] ?? null,
            'emailAddress' => $config['emailAddress'] ?? null,
            'writer' => $config['writer'] ?? null,
            'poNumber' => $config['poNumber'] ?? null,
            'releaseNumber' => $config['releaseNumber'] ?? null,
            'salesperson' => $config['salesperson'] ?? $config['outsideSalesperson'] ?? null,
            'termsCode' => $config['termsCode'] ?? null,
            'orderDate' => $config['orderDate'] ?? null,
            'invoiceDate' => $config['invoiceDate'] ?? null,
            'invoiceDueDate' => $config['invoiceDueDate'] ?? null,
            'paymentDate' => $config['paymentDate'] ?? null,
            'balanceDue' => $config['balanceDue'] ?? null,
            'shipDate' => $config['shipDate'] ?? null,
            'requiredDate' => $config['requiredDate'] ?? null,
            'shipping_street1' => $config['shipping_street1'] ?? $config['shippingAddressLine1'] ?? null,
            'shipping_street2' => $config['shipping_street2'] ?? $config['shippingAddressLine2'] ?? null,
            'shipping_city' => $config['shipping_city'] ?? $config['shippingCity'] ?? null,
            'shipping_state' => $config['shipping_state'] ?? $config['shippingState'] ?? null,
            'shipping_zip' => $config['shipping_zip'] ?? $config['postalCode'] ?? null,
            'shipping_country' => $config['shipping_country'] ?? null,
            'shippingInstructions' => str_replace('\\n', '<br>', $config['shippingInstructions'] ?? ''), //replace newline characters
            'dateCreated' => $config['dateCreated'] ?? null,
            'dateUpdated' => $config['dateUpdated'] ?? null,
        ];

        parent::__construct($data);
    }

    /**
     * @inheritDoc
     */
    public function init(): void
    {
        parent::init();
    }


    public static function find($config = []): OrderGenerationQuery
    {
        return new OrderGenerationQuery($config);
    }


    /**
     * @return Order|null
     */
    public function getOrder(): ?Order
    {
        if (null === $this->_order && !!$this->eclipseOid) {
            $this->_order = Order::find()
                ->eclipseOid($this->eclipseOid)
                ->one();
        }

        return $this->_order;
    }

    /**
     * @param Order $order
     */
    public function setOrder(Order $order)
    {
        $this->eclipseOid = $order?->eclipseOid;
        $this->_order = $order;
    }


    /**
     * @return LineItem[]|null
     */
    public function getLineItems(): array
    {
        if (null === $this->_lineItems) {
            $lineItemService = CommerceModule::getInstance()->lineItems;
            $lineItems = $this->eclipseOid ? $lineItemService->getAllLineItemsByGeneration($this) : [];
            foreach ($lineItems as $lineItem) {
                $lineItem->setGeneration($this);
            }
            $this->_lineItems = $lineItems;
        }

        return $this->_lineItems;
    }

    /**
     * @param LineItem[] $lineItems
     */
    public function setLineItems(array $lineItems)
    {
        $this->_lineItems = [];

        foreach ($lineItems as $lineItem) {
            $lineItem->setGeneration($this);
        }

        $this->_lineItems = $lineItems;
    }




    /**
     * @return CustomerAccount|null
     */
    public function getCustomerAccount(): ?CustomerAccount
    {
        if (null === $this->_customerAccount && !!$this->eclipseOid) {
            $this->_customerAccount = CustomerAccount::find()
                ->eclipseId($this->billToId)
                ->one();
        }

        return $this->_customerAccount;
    }

    /**
     * @param CustomerAccount $account
     */
    public function setCustomerAccount(CustomerAccount $account)
    {
        $this->billToId = $account?->eclipse_id;
        $this->_customerAccount = $account;
    }


    public function getShippingAddress(): object
    {
        $multiline = [
            "$this->shipping_street1",
            "$this->shipping_city, $this->shipping_state $this->shipping_zip"
        ];

        if ($this->shipping_street2) {
            array_splice($multiline, 1, 0, "$this->shipping_street2");
        }

        return (object) [
            'street1' => $this->shipping_street1,
            'street2' => $this->shipping_street2,
            'city' => $this->shipping_city,
            'state' => $this->shipping_state,
            'zip' => $this->shipping_zip,
            'country' => $this->shipping_country,
            'multiline' => $multiline,
        ];
    }

    public function getOrderStatusName(): string
    {
        if (!$this->status) return '';

        $status = $this->_orderStatus ?? OrderStatus::find()
            ->handle($this->status)
            ->cache()
            ->one();

        $this->_orderStatus = $status; //cache order status

        return $status?->title ?? $this->status;
    }

    public function getOrderStatusSearchName(): string
    {
        if (!$this->status) return '';

        $status = $this->_orderStatus ?? OrderStatus::find()
            ->handle($this->status)
            ->cache()
            ->one();

        $this->_orderStatus = $status; //cache order status

        return $status?->orderSearchName ?? $status?->title ?? $this->status;
    }


    public function getOrderStatusStyle(): string
    {
        return self::STATUS_STYLES[$this->orderStatusSearchName] ?? 'standard';
    }

    public function getRefNumber(): string
    {
        // *** NOTE TO DEVELOPER ***
        // if this ever changes, need to update refNumber method on OrderGenerationQuery

        if ($this->invoiceNumber) {
            return $this->eclipseOid . "." . str_pad($this->invoiceNumber, 3, '0', STR_PAD_LEFT);
        } else {
            return $this->eclipseOid . "-" . $this->generationId;
        }
    }


    // Ref Number but with no zeros after eclipseOid portion. Used for syncing with accountInquiry
    public function getRefNumberStandardized(): string
    {
        $pattern = "/\.0+/";
        return preg_replace($pattern, ".", $this->refNumber);
    }

    /**
     * @return string
     */
    public function getOrderType(): string
    {
        if (strtolower($this->status) == 'bid') {
            return 'Bid';
        } else if ($this->invoiceNumber) {
            return 'Invoice';
        } else {
            return 'Order';
        }
    }

    /**
     * @return float
     */
    public function getTotal(): float
    {
        $total = $this->subtotal + $this->totalTax + $this->totalShipping;

        if ($this->discountIsAvailable) $total += $this->discount;
        return $total;
    }

    /**
     * @return string
     */
    public function getInvoiceURL(): string
    {
        return '/my-account/invoice/' . $this->id;
    }

    /**
     * @return string
     */
    public function getTerms(): string
    {
        return self::TERMS_CODES[$this->termsCode] ?? $this->termsCode;
    }

    /**
     * @return bool
     */
    public function getDiscountIsAvailable(): bool
    {
        if (!$this->discount || !$this->discountDate) return false;

        if ($this->paymentDate) {
            return $this->paymentDate <= $this->discountDate;
        }

        $now = new DateTime();
        return $now < $this->discountDate;
    }
}
