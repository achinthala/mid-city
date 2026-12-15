<?php

namespace modules\ga4purchase\services;

use craft\base\Component;
use modules\midcitycommerce\elements\Order;

/**
 * GA4 Purchase Service
 *
 * Formats order data for Google Analytics 4 purchase events.
 *
 * @see https://developers.google.com/analytics/devguides/collection/ga4/set-up-ecommerce
 */
class Ga4PurchaseService extends Component
{
    /**
     * Returns order data formatted for Google Analytics 4 purchase event.
     *
     * @param Order $order
     * @return array Data structure for gtag("event", "purchase", {...})
     */
    public function getPurchaseData(Order $order): array
    {
        $items = [];
        foreach ($order->lineItems as $index => $line) {
            $product = $line->product ?? [];
            $item = $line->getItem();
            $itemName = $product['title'] ?? $line->description ?? '';
            $unitPrice = is_numeric($line->price) ? (float)$line->price : 0;

            // Get brand and category from Product entry (productsResource doesn't include these)
            $itemBrand = '';
            $itemCategory = '';
            if ($item) {
                $itemBrand = (string)($item->manufacturer ?? '');
                $productTypeCat = $item->productType->one() ?? null;
                $itemCategory = $productTypeCat ? (string)$productTypeCat->title : '';
            }

            $items[] = [
                'item_id' => (string)($line->productId ?? $line->modelNumber ?? ''),
                'item_name' => $itemName,
                'affiliation' => 'Mid-City Supply',
                'index' => $index,
                'item_brand' => $itemBrand,
                'item_category' => $itemCategory,
                'item_variant' => $line->unit ?? '',
                'price' => round((float)$unitPrice, 2),
                'quantity' => (int)$line->qty,
            ];
        }

        return [
            'transaction_id' => (string)($order->eclipseOid ?? $order->id),
            'value' => round((float)$order->total, 2),
            'tax' => round((float)$order->totalTax, 2),
            'shipping' => round((float)$order->totalShipping, 2),
            'currency' => 'USD',
            'items' => $items,
        ];
    }
}
