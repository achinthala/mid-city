<?php

namespace modules\midcitycommerce\controllers\admin;

use Craft;
use craft\elements\Category;
use craft\web\Response;
use craft\web\Controller;
use modules\midcitycommerce\CommerceModule;
use modules\midcitycommerce\elements\Order;
use modules\midcitycommerce\elements\ProductPermissionTag;
use modules\midcitycommerce\models\Cart;
use yii\web\BadRequestHttpException;

class ProductCertificationsController extends Controller
{
    const SUB_NAV = 'product-certifications';

    // Properties
    // =========================================================================
    // protected array|bool|int $allowAnonymous = ['create'];


    // Public Methods
    // =========================================================================

    public function actionIndex()
    {
        return $this->renderTemplate('commerce/product-certifications/_index', [
            'selectedSubnavItem' => self::SUB_NAV,
        ]);
    }

    /**
     * @param ?int                  $tagId  id of the CRAFT tag element
     * @param ?ProductPermissionTag $tag    Product Permission Tag Element
     */
    public function actionEdit(?int $tagId = null, ?ProductPermissionTag $tag = null)
    {

        // Ensure the user has permission to save product permission tags
        $this->requirePermission('save-product-permission-tags');

        if (!$tag) {
            // Are we editing an existing tag?
            if ($tagId) {
                $tag = ProductPermissionTag::find()->id($tagId)->one();
                if (!$tag) {
                    throw new BadRequestHttpException("Invalid permission tag ID: $tagId");
                }
            } else {
                // We're creating a new tag
                $tag = new ProductPermissionTag();
            }
        }

        return $this->renderTemplate('commerce/product-certifications/_edit', [
            'tag' => $tag,
            'isNew' => !$tag->id,
            'selectedSubnavItem' => self::SUB_NAV,
        ]);
    }


    public function actionSave(): ?Response
    {
        // Ensure the user has permission to save events
        $this->requirePermission('save-product-permission-tags');

        $tagId = $this->request->getBodyParam('tagId');

        if ($tagId) {
            $tag = ProductPermissionTag::find()->id($tagId)->one();
            if (!$tag) {
                throw new BadRequestHttpException("Invalid customer tag ID: $tagId");
            }
        } else {
            $tag = new ProductPermissionTag();
        }

        // Populate the event with the form data
        $tag->title = $this->request->getBodyParam('title');
        $tag->setFieldValuesFromRequest('fields');


        // Try to save it
        if (!Craft::$app->elements->saveElement($tag)) {
            if ($this->request->acceptsJson) {
                return $this->asJson(['errors' => $tag->getErrors()]);
            }

            $this->setFailFlash("Couldn't save Product Permissions Tag.");

            // Send the Customer Account back to the edit action
            Craft::$app->urlManager->setRouteParams([
                'tag' => $tag,
            ]);
            return null;
        }

        if ($this->request->acceptsJson) {
            return $this->asJson(['success' => true]);
        }

        $this->setSuccessFlash("Permission Tag \"$tag->title\" saved.");
        return $this->redirectToPostedUrl($tag);
    }

    public function actionDelete(?int $tagId = null, ?ProductPermissionTag $tag = null): Response
    {
        // Ensure the user has permission to delete product permissions tag
        $this->requirePermission('delete-product-permissions-tags');

        if (!$tag && !$tagId) {
            // get tag ID from body params if not passed directly
            $tagId = $this->request->getBodyParam('tagId');

            if (!$tagId) {
                throw new BadRequestHttpException("A user ID is required");
            }
        }

        $tag = $tag ?? ProductPermissionTag::find()->id($tagId)->one();
        if (!$tag) {
            throw new BadRequestHttpException("Invalid permissions tag ID: $tagId");
        }


        // Try to delete it
        if (!Craft::$app->elements->deleteElement($tag) ) {
            if ($this->request->acceptsJson) {
                return $this->asJson(['errors' => $tag->getErrors()]);
            }

            $this->setFailFlash('Couldn’t delete Product Permissions Tag.');

            // Send the Permissions Tag back to the edit action
            Craft::$app->urlManager->setRouteParams([
                'tagId' => $tag->id,
            ]);
            return null;
        }


        return $this->redirectToPostedUrl($tag);
    }
}
