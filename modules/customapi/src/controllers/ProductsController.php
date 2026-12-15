<?php

namespace modules\customapi\controllers;

use Carbon\Carbon;
use Craft;
use craft\web\Response;
use craft\web\Controller;
use modules\customapi\CustomApiModule;
use modules\customapi\services\ProductGroupsService;
use modules\customapi\services\ProductsService;
use modules\eclipse\services\ProductsService as EclipseProductsService;
use modules\midcitycommerce\CommerceModule;
use modules\midcitycommerce\services\OrderGenerationService;

class ProductsController extends Controller
{
    // Properties
    // =========================================================================

    protected array|bool|int $allowAnonymous = ['index', 'filter-options', 'search', 'search-log', 'recommendations', 'product-by-mc'];

    private $_startTime;


    // Hooks
    // =========================================================================

    /**
     * @inheritdoc
     */
    public function beforeAction($action): bool
    {
        $this->_startTime = Carbon::now();

        if ($action->id === 'search-log') {
            $this->enableCsrfValidation = false;
        }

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

    public function actionFilterOptions(): Response
    {
        $ps = CustomApiModule::getInstance()->products;

        Craft::$app->getResponse()->getHeaders()->set('Access-Control-Allow-Origin', '*');
        $params = Craft::$app->request->getQueryParams();

        if (!isset($params['productType'])) {
            return $this->asJson('ERROR - must provide a product category ID as param "productType"');
        }

        if (!isset($params['keys'])) {
            return $this->asJson('ERROR - must provide filter paramaters as param "keys"');
        }

        $filters = explode(",", $params['keys']);
        $data = $ps->getFilterOptionCounts($params, $filters);
        return $this->asJson($data['filter_counts']);
    }

    public function actionIndex(): Response
    {
        $ps = CustomApiModule::getInstance()->products;

        Craft::$app->getResponse()->getHeaders()->set('Access-Control-Allow-Origin', '*');
        $params = Craft::$app->request->getQueryParams();
        $filters = isset($params['filters']) ? explode(",", $params['filters']) : null;
        $data = $ps->getFilterOptionCounts($params, $filters);

        return $this->asJson($data);
    }

    public function actionSearch(): Response
    {
        $ps = CustomApiModule::getInstance()->products;
        
        Craft::$app->getResponse()->getHeaders()->set('Access-Control-Allow-Origin', '*');
        $query = Craft::$app->request->getQueryParam('q');

        $products = $ps->searchProducts($query);

        return $this->asJson($products);
    }

    /**
     * Near-miss MC query capture for InstantSearch / header search (browser → Algolia has no Craft hop).
     * Writes: no results for: [mc_candidate] {q}
     */
    public function actionSearchLog(): Response
    {
        Craft::$app->getResponse()->getHeaders()->set('Access-Control-Allow-Origin', '*');

        $q = Craft::$app->request->getBodyParam('q');
        if ($q === null || $q === '') {
            $raw = Craft::$app->request->getRawBody();
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded) && isset($decoded['q'])) {
                    $q = $decoded['q'];
                }
            }
        }
        if ($q === null || $q === '') {
            $q = Craft::$app->request->getQueryParam('q');
        }

        $q = is_string($q) ? trim($q) : '';
        if ($q !== '') {
            CommerceModule::log('no results for: [mc_candidate] ' . $q, 'search');
        }

        return $this->asJson(['ok' => true]);
    }

    /**
     * Algolia Recommend — related / bought-together products for search results UI.
     *
     * JSON: { blocks, recommendations, modelUsed, modelTitle, enabledModels }
     *
     * @see https://www.algolia.com/doc/rest-api/recommend/
     */
    public function actionRecommendations(): Response
    {
        Craft::$app->getResponse()->getHeaders()->set('Access-Control-Allow-Origin', '*');

        $qParam = Craft::$app->request->getQueryParam('q');
        $objectParamRaw = Craft::$app->request->getQueryParam('objectID')
            ?? Craft::$app->request->getQueryParam('objectId');
        $q = is_string($qParam) ? $qParam : null;
        $objectId = null;
        if (is_string($objectParamRaw) || is_int($objectParamRaw)) {
            $objectId = trim((string) $objectParamRaw);
            if ($objectId === '') {
                $objectId = null;
            }
        }

        $module = Craft::$app->getModule('algolia-search');
        $payload = [
            'blocks' => [],
            'recommendations' => [],
            'modelUsed' => null,
            'modelTitle' => null,
            'enabledModels' => [],
        ];
        if ($module !== null) {
            $payload = $module->recommend->getProductRecommendations($q, $objectId);
        }

        return $this->asJson($payload);
    }

    public function actionProductByMc(int $productId): Response
    {

        $ps = new ProductsService();
        $eps = new EclipseProductsService();

        Craft::$app->getResponse()->getHeaders()->set('Access-Control-Allow-Origin', '*');

        try {

            // ================================================ //
            // This section is accessible anonymously           //
            // ================================================ //
            $product = $ps->getProductByMc($productId, true);
            if (!$product) throw new \Exception("Product not found");

            $return = [
                'product' => $product
            ];

            // ================================================ //
            // check if user is logged in to get eclipse data   //
            // ================================================ //

            $userSession = Craft::$app->getUser();
            $user = $userSession->getIdentity();
            if ($user) {
                $data = $eps->loadProducts([$productId]);
                $return['data'] = $data[0];
            }
            // ================================================ //


            return $this->asJson($return);
        } catch (\Error $err) {
            Craft::$app->getResponse()->setStatusCode(401);
            return $this->asJson([
                'errorCode' => 401,
                'error' => $err,
            ]);
        }
    }

    public function actionUserProductDetails(int $itemId): Response
    {
        $pgs = new ProductGroupsService();
        $ogs = new OrderGenerationService();

        $groups = $pgs->getGroups() ?? [];
        $editableGroups = array_values(array_filter( $groups, function($group) {
            return $group->editable;
        }));

        $return = [
            'productGroups' => $editableGroups,
            'lastOrdered' => $ogs->getLastOrdered($itemId)
        ];

        return $this->asJson($return);
    }
}
