<?php

namespace modules\midcitycommerce\controllers\admin;

use Craft;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use modules\customapi\elements\Product;
use modules\midcitycommerce\models\ProductGroupReplacement;
use modules\midcitycommerce\services\BulkEditService;
use modules\midcitycommerce\services\ProductGroupReplacementService;
use modules\midcitycommerce\services\SuppliSsoSyncService;
use yii\web\ForbiddenHttpException;
use yii\web\Response as YiiResponse;

class ToolsController extends Controller
{
    const SUB_NAV = 'tools';

    const PERMISSION_PRODUCT_BULK_EDIT = 'mcc:product-bulk-edit';
    const PERMISSION_PRODUCT_GROUP_REPLACEMENT = 'mcc:product-group-replacement';
    const PERMISSION_SUPPLI_SSO_SYNC = 'mcc:suppli-sso-sync';

    // Properties
    // =========================================================================
    // protected array|bool|int $allowAnonymous = ['create'];


    // Hooks
    // =========================================================================

    /**
     * Sends a rendered template response.
     *
     * @param string $template The name of the template to load
     * @param array $variables The variables that should be available to the template
     * @param string|null $templateMode The template mode to use
     * @return YiiResponse
     * @throws InvalidArgumentException if the view file does not exist.
     */
    public function renderTemplate(string $template, array $variables = [], ?string $templateMode = null): YiiResponse
    {

        $variables['permissionsToView'] = [
            'commerce/tools/product-bulk-edit' => self::PERMISSION_PRODUCT_BULK_EDIT,
            'commerce/tools/product-group-replacement' => self::PERMISSION_PRODUCT_GROUP_REPLACEMENT,
            'commerce/tools/suppli-sso-sync' => self::PERMISSION_SUPPLI_SSO_SYNC,
        ];

        return parent::renderTemplate($template, $variables, $templateMode);
    }


    // Public Methods
    // =========================================================================

    public function actionIndex()
    {
        return $this->renderTemplate('commerce/tools/_index', [
            'selectedSubnavItem' => self::SUB_NAV,
        ]);
    }

    public function actionSuppliSsoSync()
    {
        $this->requirePermission(self::PERMISSION_SUPPLI_SSO_SYNC);

        $service = new SuppliSsoSyncService();
        $extraUsers = $service->getExtraUsers();

        return $this->renderTemplate('commerce/tools/_suppli-sso-sync', [
            'selectedSubnavItem' => self::SUB_NAV,
            'group' => $service->getGroup(),
            'pendingQuery' => $service->getPendingUsersQuery(),
            'pendingCount' => count($service->getPendingUserIds()),
            'extraUsers' => $extraUsers,
            'extraCount' => count($extraUsers),
        ]);
    }

    public function actionRunSuppliSsoSync()
    {
        $this->requirePermission(self::PERMISSION_SUPPLI_SSO_SYNC);
        $this->requirePostRequest();

        $removeExtras = (bool)Craft::$app->request->getBodyParam('removeExtras');

        $service = new SuppliSsoSyncService();

        if (!$service->getGroup()) {
            $this->setFailFlash('The Suppli SSO user group could not be found.');
            return $this->redirect(UrlHelper::cpUrl('commerce/tools/suppli-sso-sync'));
        }

        $result = $service->syncAll(false, $removeExtras);

        if ($result['errors']) {
            $this->setFailFlash(
                'Suppli SSO sync finished with errors. Added ' . $result['added']
                . ', removed ' . $result['removed'] . '.'
            );
        } else {
            $this->setSuccessFlash(
                'Assigned ' . $result['added'] . ' customer'
                . ($result['added'] === 1 ? '' : 's')
                . ' to Suppli SSO'
                . ($removeExtras ? ', removed ' . $result['removed'] : '')
                . '.'
            );
        }

        return $this->redirect(UrlHelper::cpUrl('commerce/tools/suppli-sso-sync'));
    }

    public function actionProductBulkEdit(array $data = [], array $errors = []) {

        $reload = Craft::$app->request->getQueryParam('reload');
        if ($reload) {
            if ($data) {
                // if data was submitted, we don't want to keep reloading. Send signal to template to update url
                $data['clearQuery'] = true;

            } else {
                // reload property is there, but no other params sent. We should populate the form with the reload data.

                $bulkEditService = new BulkEditService();
                $bulkEdit = $bulkEditService->getBulkEditHistoryByUid($reload);
    
                if ($bulkEdit) {
                    $data['productIds'] = $bulkEdit->mcInputRaw;
                    $data['notice'] = $bulkEdit->notice;
                    $data['permissionTags'] = $bulkEdit->permissionTagIds;
                    $data['permissionTagsMethod'] = $bulkEdit->permissionTagsMethod;
                    $data['updateFields'] = [
                        'notice' => !is_null($bulkEdit->notice),
                        'permissionTags' => !is_null($bulkEdit->permissionTagIds),
                    ];
                } else {
                    Craft::$app->getSession()->setError('Could not reload the selected bulk edit history');
                }
            }
        }

        $this->requirePermission(self::PERMISSION_PRODUCT_BULK_EDIT);

        return $this->renderTemplate('commerce/tools/_product-bulk-edit', [
            'selectedSubnavItem' => self::SUB_NAV,
            'data' => $data,
            'updateFields' => $data['updateFields'] ?? [],
            'errors' => $errors,
        ]);
    }

    public function actionProductBulkEditDetails(int $id) {

        $bulkEditService = new BulkEditService();
        $bulkEdit = $bulkEditService->getBulkEditHistoryById($id);

        if (!$bulkEdit) {
            Craft::$app->getSession()->setError('Could not find the requested bulk edit record');
            return $this->redirect(UrlHelper::cpUrl('commerce/tools/product-bulk-edit-history'));
        }

        return $this->renderTemplate('commerce/tools/_product-bulk-edit-details', [
            'selectedSubnavItem' => self::SUB_NAV,
            'data' => $bulkEdit,
        ]);
        
    }

    public function actionProductBulkEditHistory() {

        $this->requirePermission(self::PERMISSION_PRODUCT_BULK_EDIT);

        $bulkEditService = new BulkEditService();
        $query = $bulkEditService->getHistoryQuery();

        return $this->renderTemplate('commerce/tools/_product-bulk-edit-history', [
            'selectedSubnavItem' => self::SUB_NAV,
            'historyQuery' => $query,
        ]);
    }

    public function actionBulkUpdateProducts() {

        try {
            $this->requirePermission(BulkEditService::getProductEditPermission());
        } catch (ForbiddenHttpException $e) {
            $this->setFailFlash($e->getMessage());
            return null;
        }

        $productIds = Craft::$app->request->getBodyParam('productIds', '');
        $notice = Craft::$app->request->getBodyParam('notice', '');
        $permissionTags = Craft::$app->request->getBodyParam('permissionTags', null);
        $permissionTagsMethod = Craft::$app->request->getBodyParam('permissionTagsMethod', null);
        $updateFields = Craft::$app->request->getBodyParam('updateFields', []);

        $returnData = [
            'data' => [
                'productIds' => $productIds,
                'notice' => $notice,
                'permissionTags' => $permissionTags,
                'permissionTagsMethod' => $permissionTagsMethod,
                'updateFields' => $updateFields,
            ],
            'errors' => []
        ];

        // =========== Error Checks =========== //
        // product IDs field is required
        if (empty($productIds)) {
            $returnData['errors']['productIds'] = ['This field is required.'];
        }

        // make sure we are updating at least one field
        $hasUdpateField = false;
        foreach($updateFields as $val) {
            if ($val) {
                $hasUdpateField = true;
                break;
            }
        }
        if (!$hasUdpateField) {
            $returnData['errors']['message'] = ['At least one update field is required.'];
        }
        // ==================================== //
        
        // send data back to bulk edit screen when complete
        Craft::$app->urlManager->setRouteParams($returnData);


        // return errors if present
        if (!empty($returnData['errors'])) {
            $this->setFailFlash('Failed to update');
            return null;
        }


        // filter update data by allowed updateFields
        $updateData = [];
        if ($updateFields['notice'] ?? false) $updateData['notice'] = $notice;
        if ($updateFields['permissionTags'] ?? false) {
            $updateData['permissionTags'] = $permissionTags;
            $updateData['permissionTagsMethod'] = $permissionTagsMethod;
        }

        $updateService = new BulkEditService();

        $results = $updateService->bulkUpdate($productIds, $updateData);
        if ( !($results['success'] ?? false) ) {
            $this->setFailFlash('Failed to update');
            return null;
        }

        $this->setSuccessFlash($results['message'] ?? 'Products Updated!');
        return null;
        // return $this->redirectToPostedUrl();
    }


    // Product Group Replacement

    public function actionProductGroupReplacement(array $data = [], array $errors = []) {

        $this->requirePermission(self::PERMISSION_PRODUCT_GROUP_REPLACEMENT);

        // Get product section for element select criteria
        $productSection = Product::getProductSection();
        $productSource = 'section:' . $productSection?->uid;

        return $this->renderTemplate('commerce/tools/_product-group-replacement', [
            'selectedSubnavItem' => self::SUB_NAV,
            'productSource' => $productSource,
            'data' => $data,
            'errors' => $errors,
        ]);
    }

    public function actionProductGroupReplacementDetails(int $id) {

        $this->requirePermission(self::PERMISSION_PRODUCT_GROUP_REPLACEMENT);

        $pgrService = new ProductGroupReplacementService();
        $replacement = $pgrService->getProductGroupReplacementById($id);

        if (!$replacement) {
            Craft::$app->getSession()->setError('Could not find the requested product group replacement record');
            return $this->redirect(UrlHelper::cpUrl('commerce/tools/product-group-replacement-history'));
        }

        return $this->renderTemplate('commerce/tools/_product-group-replacement-details', [
            'selectedSubnavItem' => self::SUB_NAV,
            'data' => $replacement,
        ]);
        
    }

    public function actionProductGroupReplacementHistory() {

        $this->requirePermission(self::PERMISSION_PRODUCT_GROUP_REPLACEMENT);

        // $bulkEditService = new BulkEditService();
        $pgr = new ProductGroupReplacementService();
        $query = $pgr->getReplacementQuery();

        return $this->renderTemplate('commerce/tools/_product-group-replacement-history', [
            'selectedSubnavItem' => self::SUB_NAV,
            'historyQuery' => $query,
        ]);
    }

    public function actionBulkReplaceProductGroupItems() {

        $this->requirePermission(self::PERMISSION_PRODUCT_GROUP_REPLACEMENT);

        $originalItemIds = Craft::$app->request->getBodyParam('itemId', null);
        $replacementItemIds = Craft::$app->request->getBodyParam('replacementItemId', null);
        $sendEmail = Craft::$app->request->getBodyParam('sendEmail', false);
        $emailBody = Craft::$app->request->getBodyParam('emailBody', '');

        $originalItemArray = $originalItemIds ? Product::find()->status(null)->id($originalItemIds)->all() : [];
        $replacementItemArray = $replacementItemIds ? Product::find()->status(null)->id($replacementItemIds)->all() : [];

        $returnData = [
            'data' => [
                'originalProduct' => $originalItemArray,
                'replacementProduct' => $replacementItemArray,
                'sendEmail' => $sendEmail,
                'emailBody' => $emailBody,
            ],
            'errors' => []
        ];

        // =========== Error Checks =========== //
        // original item ID field is required
        if (empty($originalItemArray)) {
             $returnData['errors']['itemId'] = ['Original Product is a required field.'];
        }

        // replacement item ID field is required
        if (empty($replacementItemArray)) {
             $returnData['errors']['replacementItemId'] = ['Replacement Product is a required field.'];
        }

        // ==================================== //


        // return errors if present
        if (!empty($returnData['errors'])) {
            $this->setFailFlash('Failed to update');
            Craft::$app->urlManager->setRouteParams($returnData);
            return null;
        }

        try {

            // Find existing product group lines with the original product
            error_log('Finding product group lines with original product ID: ' . implode(', ', $originalItemIds));
            $pgrs = new ProductGroupReplacementService();
            $results = $pgrs->replaceProductInGroups($originalItemIds[0], $replacementItemIds[0], $sendEmail, $emailBody);

            error_log('Product group replacement results: ' . print_r($results, true));

            if ( !($results['success'] ?? false) ) {
                throw new \Exception($results['message'] ?? 'Failed to replace products');
            }

            $this->setSuccessFlash($results['message'] ?? 'Successfully replaced products!');

            // send results to front-end for display
            $returnData['data']['results'] = $results;
            Craft::$app->urlManager->setRouteParams($returnData);

            return null;
        } catch (\Exception $e) {
            $this->setFailFlash($e->getMessage());
            Craft::$app->urlManager->setRouteParams($returnData);
            return null;
        }
    }

    public function actionRevertReplacement(?int $replacementId = null, ?ProductGroupReplacement $replacement = null) {        

         if (!$replacement && !$replacementId) {
            // get replacement ID from body params if not passed directly
            $replacementId = Craft::$app->request->getBodyParam('replacementId');

            if (!$replacementId) {
                throw new \Exception("A replacement ID is required");
            }

            // get replacement ID from body params if not passed directly
            $replacementId = Craft::$app->request->getBodyParam('replacementId');

            if (!$replacementId) {
                throw new \Exception("A replacement ID is required");
            }
        }
        $pgrService = new ProductGroupReplacementService();

        if (!$replacement) {
            $replacement = $pgrService->getProductGroupReplacementById($replacementId);
        }


        try {
            if ($replacement->reverted) {
                throw new \Exception("This replacement has already been reverted");
            }

            $result = $pgrService->revertReplacement($replacement);

            if (!$result) {
                throw new \Exception('Failed to revert replacement');
            }

            // if ( !($result['success'] ?? false) ) {
            //     throw new \Exception($result['message'] ?? 'Failed to revert replacement');
            // }

            $this->setSuccessFlash($result['message'] ?? 'Successfully reverted replacement!');

            return $this->redirect(UrlHelper::cpUrl('commerce/tools/product-group-replacement-history'));
        } catch (\Exception $e) {
            $this->setFailFlash($e->getMessage());
            return $this->redirect(UrlHelper::cpUrl('commerce/tools/product-group-replacement-history/' . $replacement->id));
        }
    }
}
