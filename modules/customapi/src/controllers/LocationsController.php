<?php

namespace modules\customapi\controllers;

use Craft;
use craft\web\Response;
use craft\web\Controller;
use modules\customapi\CustomApiModule;


class LocationsController extends Controller
{
    // Properties
    // =========================================================================

    protected array|bool|int $allowAnonymous = ['index'];


    // Public Methods
    // =========================================================================

    public function actionIndex(): Response
    {
        $ls = CustomApiModule::getInstance()->locations;

        Craft::$app->getResponse()->getHeaders()->set('Access-Control-Allow-Origin', '*');
        $params = Craft::$app->request->getQueryParams();
        $locations = $ls->filterLocations($params);
        $returnData = $ls->locationsResource($locations);

        return $this->asJson($returnData);
    }
}
