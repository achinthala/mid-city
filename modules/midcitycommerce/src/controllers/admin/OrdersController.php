<?php

namespace modules\midcitycommerce\controllers\admin;

use craft\helpers\UrlHelper;
use craft\web\Controller;
use modules\midcitycommerce\elements\Order;

class OrdersController extends Controller
{
    const SUB_NAV = 'orders';

    // Properties
    // =========================================================================
    // protected array|bool|int $allowAnonymous = ['create'];


    // Public Methods
    // =========================================================================

    public function actionIndex() {
        return $this->renderTemplate('commerce/orders/_index', [
            'selectedSubnavItem' => self::SUB_NAV
        ]);
    }

    public function actionSingle($orderId) {
        $order = Order::find()
            ->id($orderId)
            ->withAll()    
            ->one();

        if (!$order) {
            $this->setFailFlash('Couldn’t find order.');
            // get admin url for commerce/orders
            $redirect = UrlHelper::cpUrl('commerce/orders');
            return $this->redirect($redirect);
        }
        return $this->renderTemplate('commerce/orders/_single', [
            'order' => $order,
            'orderId' => $orderId,
            'selectedSubnavItem' => self::SUB_NAV
        ]);
    }
}
