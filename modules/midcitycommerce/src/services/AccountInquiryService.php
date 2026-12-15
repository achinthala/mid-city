<?php

namespace modules\midcitycommerce\services;

use Craft;
use DateTime;
use modules\customeraccounts\elements\CustomerAccount;
use modules\eclipse\services\EclipseService;
use modules\midcitycommerce\db\Table;
use modules\midcitycommerce\models\OrderGeneration;
use yii\base\Component;


/**
 * 
 */
class AccountInquiryService extends Component
{

    /**
     * @param   object  $query  URL query parameters
     * @return  object
     */
    public function eclipseAccountInquiry(object $query): object {

        $es = new EclipseService();

        $date = null;
        if (isset($query->month) && isset($query->year)) {
            $now = new DateTime();
            $date = new DateTime("last day of $query->year" . "-$query->month"); //last day of month selected

            // max allowed date should be today
            $date = min($date, $now);
        }

        $includeDetails = true;
        if (isset($query->inquiryDetails)) {
            $includeDetails = $query->inquiryDetails === "true";
        }

        $params = (object) [
            'date' => $date,
            'ARInquiryDetails' => $includeDetails,
            'pageNum' => $query->pageNum ?? 1,
        ];
        
        // get date from query
        $results = $es->getAccountInquiry($params);

        return $this->accountInquiryResource($results);
    }


    /**
     * @param   object  $data   Eclipse Data
     * @return  object
     */
    public function accountInquiryResource(object $data): object {

        //============================//
        //======== ORDER DATA ========//
        //============================//

        $orderData = $data->arInquiryOrderData ?? [];

        // sort by date (newest to oldest)
        usort($orderData, fn($a, $b) => $b->date > $a->date);

        // get list of all eclipse IDs to search for craft records (need for invoice urls)
        $orderIds = array_map(fn($order) => $order->id, $orderData);

        // find matching craft generations
        // IMPORTANT: refNumbers([]) adds no WHERE clause, so ->all() would load every
        // order generation (~28s on staging). Skip the query when Eclipse returned no lines.
        $genByRef = [];
        if ($orderIds) {
            $genTable = Table::rawTableName(Table::ORDER_GENERATIONS);
            $generations = OrderGeneration::find()
                ->select(["$genTable.id", "$genTable.eclipseOid", "$genTable.generationId", "$genTable.invoiceNumber"])
                ->refNumbers($orderIds)
                ->cache(300)
                ->all();

            foreach ($generations as $gen) {
                $genByRef[$gen->refNumberStandardized] = $gen;
            }
        }


        // track anything missing so we can log it
        $missingOrders = [];

        // map orders from inquiry data
        $orders = array_map(function($order) use ($genByRef, &$missingOrders) {
            $orderDate = new \DateTime($order->date);
            $orderDate = $orderDate->format("M d, Y");

            $paymentDate = null;
            if ($order->paymentDate) {
                $paymentDate = new \DateTime($order->paymentDate);
                $paymentDate = $paymentDate->format("M d, Y");
            }

            $refNumStandardized = preg_replace("/\.0+/", ".", $order->id);
            $refNumStandardized = preg_replace("/\-0+/", "-", $refNumStandardized);
            $generation = $genByRef[$refNumStandardized] ?? null;

            // add to missing orders if not found
            if (!$generation) $missingOrders[] = $order->id;


            // process age
            $age = trim($order->age);
            $age = [
                'FUT' => 'Future',
                'CUR' => 'Current',
                '0' => 'Future',
                '1+' => 'Current',
                '31+' => '31-60',
                '61+' => '61-90',
                '91+' => '91-120',
                '120+' => '120+'
            ][$age] ?? $age;

            return (object)[
                'eclipseOid' => $order->id,
                'date' => $orderDate,
                'dateTimestamp' => $order->date,
                'paymentDate' => $paymentDate ?? "",
                'poNumber' => $order->customerPo,
                'amount' => $order->amount?->value ?? 0,
                'payment' => $order->payment?->value ?? 0,
                'balance' => $order->balance?->value ?? 0,
                // 'prevBalance' => $order->balanceFwd ?? 0,
                'age' => $age,

                'id' => $generation?->id,
                'invoiceUrl' => $generation?->invoiceUrl,
            ];
        }, $orderData);

        // log missing orders, if any
        if ($missingOrders) {
            error_log("missing orders for account inquiry:");
            error_log(json_encode($missingOrders));
        }


        //===  calculate balances ===//

        $payments = 0;
        $charges = 0;

        foreach ($orders as $order) {
            if ($order->amount > 0) {
                $charges += $order->amount;
            } else {
                $payments += $order->amount;
            }
        }

        //============================//
        //============================//

        $customerAccount = CustomerAccount::find()->eclipseId($data->customerId)->one();

        return (object)[
            'customerAccount' => $customerAccount?->title,
            'customerId' => $data->customerId,
            'terms' => $data->terms,
            'creditLimit' => $data->creditLimit?->value,
            'creditAvailable' => $data->creditAvailable?->value,
            'totalMTD' => $data->totalMTD?->value, // also salesMTD and directMTD
            'totalYTD' => $data->totalYTD?->value, // also salesYTD and directYTD
            'paymentDays' => $data->paymentDays,

            'future' => $data->future?->value,
            'current' => $data->current?->value,
            'balance30to61' => $data->balance30to61?->value,
            'balance61to90' => $data->balance61to90?->value,
            'balance91to120' => $data->balance91to120?->value,
            'balanceOver120' => $data->balanceOver120?->value,
            'total' => $data->total?->value,

            // calculated summary items
            'previousBalance' => end($orders)?->prevBalance ?? $data->total?->value,
            'payments' => $payments,
            'charges' => $charges,

            'orders' => $orders,

            // for pagination
            'pageCount' => $data->pageCount,
        ];
    }
}