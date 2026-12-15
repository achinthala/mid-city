<?php

namespace modules\eclipse\services;

use Craft;
use craft\elements\User;
use modules\eclipse\services\EclipseService;
use yii\base\Component;

class OrdersService extends Component
{

    const REQUIRED_FIELDS = [
        'priceBranch',
        'shipBranch',
        'billToCustomer',
        'shipToCustomer',
        'orderStatus',
        'salesSource',
        'customerPONumber',
        'shipVia',
        'telephone',
        'email',
        'street1',
        'city',
        'state',
        'postalCode',
        'shippingInstructions',
        'lines',
    ];


    /**
     * Entry point to submit an order to Eclipse. Will receive data and parse required fields before submitting to eclipse service
     * @param   array   $data
     * @param   bool    $preview    optional - default is false
     * @return  object
     */
    public function submitOrder(array $data, bool $preview = false):object {

        $es = new EclipseService();
        

        $requiredFields = $preview ? [
            'priceBranch',
            'shipBranch',
            'billToCustomer',
            'shipToCustomer',
            'customerPONumber',
        ] : self::REQUIRED_FIELDS;

        foreach($requiredFields as $field) {
            if (!isset($data[$field])) throw new \Exception("submitOrder data is missing the required field '$field'", 500);
        }

        $this->_stringify($data);

        $results = $es->submitOrder($data, null, $preview);

        return (object)$results;
    }


    // Private Methods
    // =========================================================================


    /**
     * convert all nested data numbers to strings
     * @param array &$data
     */
    private function _stringify(array &$data) {
        foreach ($data as &$item) {
            if (is_object($item) || is_array($item)) {
                $this->_stringify($item);
            }
            if (is_numeric($item)) {
                $item = (string)$item;
            }
        }
    }

    private function _authUser(): User {
        $userSession = Craft::$app->getUser();
        $user = $userSession->getIdentity();
        return $user;
    }
}