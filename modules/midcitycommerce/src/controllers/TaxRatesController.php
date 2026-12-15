<?php

namespace modules\midcitycommerce\controllers;

use Craft;
use craft\elements\Entry;
use craft\web\Response;
use craft\web\Controller;
use modules\midcitycommerce\CommerceModule;
use modules\midcitycommerce\services\TaxRateService;

class TaxRatesController extends Controller
{
    protected array|bool|int $allowAnonymous = ['lookup'];

    public function actionLookup() {
        $trs = new TaxRateService();

        $params = Craft::$app->request->getQueryParams();
        $branchId = $params['branch_id'] ?? null;

        if ($branchId) {
            $branch = Entry::find()
                ->section('stores')
                ->warehouseId($branchId)
                ->one();

            if (!$branch) {
                throw new \Exception("Invalid branch ID");
            }

            $addressParams = array_filter([
                'state' => $branch->address->state,
                'city' => $branch->address->city,
                'zip' => $branch->address->zip,
                'country' => $branch->address->country,
            ]);
        } else {
            $addressParams = array_filter([
                'state' => $params['state'] ?? null,
                'city' => $params['city'] ?? null,
                'zip' => $params['zip'] ?? null,
                'country' => $params['country'] ?? null,
            ]);
        }



        $taxRate = $trs->getTaxRate($addressParams);

        return $this->asJson([
            'search_params' => $addressParams,
            'tax_rate' => $taxRate
        ]);
    }

}