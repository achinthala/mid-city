<?php

namespace modules\ga4purchase;

use Craft;
use modules\ga4purchase\services\Ga4PurchaseService;
use yii\base\Module;

/**
 * GA4 Purchase Event Module
 *
 * Provides Google Analytics 4 purchase event data formatting for ecommerce orders.
 * Integrates with the commerce module to transform order data for gtag("event", "purchase", {...}).
 *
 * @see https://developers.google.com/analytics/devguides/collection/ga4/set-up-ecommerce
 *
 * @property Ga4PurchaseService $purchase
 */
class Ga4PurchaseModule extends Module
{
    /**
     * @var string The module ID
     */
    public $id = 'ga4-purchase';

    public function init(): void
    {
        parent::init();

        Craft::setAlias('@ga4-purchase', __DIR__);

        $this->setComponents([
            'purchase' => Ga4PurchaseService::class,
        ]);
    }
}
