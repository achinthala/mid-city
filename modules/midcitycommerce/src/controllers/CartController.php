<?php

namespace modules\midcitycommerce\controllers;

use Carbon\Carbon;
use Craft;
use craft\web\Response;
use craft\web\Controller;
use modules\midcitycommerce\CommerceModule;
use modules\midcitycommerce\models\Cart;


class CartController extends Controller
{
    // Properties
    // =========================================================================

    // protected array|bool|int $allowAnonymous = ['index'];

    private $_startTime;


    // Hooks
    // =========================================================================

    /**
     * @inheritdoc
     */
    public function beforeAction($action): bool
    {
        $this->_startTime = Carbon::now();
        return parent::beforeAction($action);
    }

    /**
     * @inheritdoc
     */
    public function afterAction($action, $result)
    {
        if ($this->_startTime) {
            $totalTime = Carbon::now()->diffInMilliseconds($this->_startTime);
            CommerceModule::log($action->uniqueId . ": $totalTime ms", "endpoints");
        }
        return $result;
    }



    // Public Methods
    // =========================================================================

    public function actionIndex(): Response
    {
        Craft::$app->getResponse()->getHeaders()->set('Access-Control-Allow-Origin', '*');

        // $params = Craft::$app->request->getQueryParams();

        $cart = new Cart();

        return $this->asJson($cart->formatForApiResponse());
    }

    public function actionUpdate(): Response
    {
        Craft::$app->getResponse()->getHeaders()->set('Access-Control-Allow-Origin', '*');
        
        $cart = new Cart();
        $items = Craft::$app->request->getBodyParam('items');

        $cart->updateItems($items);

        return $this->asJson($cart->formatForApiResponse());
    }

    public function actionAdd(): Response
    {
        try {  
            Craft::$app->getResponse()->getHeaders()->set('Access-Control-Allow-Origin', '*');
    
            $params = Craft::$app->request->getBodyParams();
            $cart = new Cart();
            $cart->addItem($params);
    
            return $this->asJson($cart->formatForApiResponse());
        } catch(\Exception $err) {
            Craft::$app->getResponse()->setStatusCode(500);
            return $this->asJson([
                'errorCode' => $err->getCode(),
                'error' => $err->getMessage(),
            ]);
        }
    }

    public function actionAddMultiple(): Response
    {
        // try {  
            Craft::$app->getResponse()->getHeaders()->set('Access-Control-Allow-Origin', '*');
    
            $params = Craft::$app->request->getBodyParams();
            $cart = new Cart();

            if (isset($params['items']) && is_iterable($params['items'])) {
                $cart->addMultipleItems($params['items']);
            } elseif (isset($params['ids']) && is_iterable($params['ids'])) {
                $cart->addMultipleById($params['ids']);
            } else {
                throw new \Exception("Invalid data submission - must include param 'ids' of type array");
            }
    
            return $this->asJson($cart->formatForApiResponse());
        // } catch(\Error $err) {
        //     Craft::$app->getResponse()->setStatusCode(401);
        //     return $this->asJson([
        //         'errorCode' => 401,
        //         'error' => $err->getMessage(),
        //     ]);
        // }
    }

    public function actionDestroy(): Response
    {
        Craft::$app->getResponse()->getHeaders()->set('Access-Control-Allow-Origin', '*');
        $cart = new Cart();
        $cart->empty();

        return $this->asJson([
            'success' => true
        ]);
    }

    public function actionClearPriceChangeNotification(): Response {
        Craft::$app->getResponse()->getHeaders()->set('Access-Control-Allow-Origin', '*');

        $cart = new Cart();
        $cart->clearPriceChangeNotification();

        return $this->asJson([
            'success' => true
        ]);
    }
}
