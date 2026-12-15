<?php

namespace modules\midcitycommerce\controllers\admin;

use Craft;
use craft\web\Response;
use craft\web\Controller;
use modules\midcitycommerce\elements\BuyLineGroup;
use yii\web\BadRequestHttpException;

class BuyLineGroupsController extends Controller
{
    const SUB_NAV = 'buy-line-groups';

    // Properties
    // =========================================================================
    // protected array|bool|int $allowAnonymous = ['create'];


    // Public Methods
    // =========================================================================

    public function actionIndex()
    {
        return $this->renderTemplate('commerce/buy-line-groups/_index', [
            'selectedSubnavItem' => self::SUB_NAV,
        ]);
    }

    /**
     * @param ?int                  $id     id of the buy line group element
     * @param ?BuyLineGroup $blg    element
     */
    public function actionEdit(?int $id = null, ?BuyLineGroup $blg = null)
    {

        // Ensure the user has permission to save customer accounts
        $this->requirePermission('save-buy-line-groups');

        if (!$blg) {
            // Are we editing an existing group?
            if ($id) {
                $blg = BuyLineGroup::find()->id($id)->one();
                if (!$blg) {
                    throw new BadRequestHttpException("Invalid customer account ID: $id");
                }
            } else {
                // We're creating a new group
                $blg = new BuyLineGroup();
            }
        }

        return $this->renderTemplate('commerce/buy-line-groups/_edit', [
            'element' => $blg,
            'isNew' => !$blg->id,
            'selectedSubnavItem' => self::SUB_NAV,
        ]);
    }


    public function actionSave(): ?Response
    {
        // Ensure the user has permission to save events
        $this->requirePermission('save-buy-line-groups');

        $id = $this->request->getBodyParam('id');

        if ($id) {
            $blg = BuyLineGroup::find()->id($id)->one();
            if (!$blg) {
                throw new BadRequestHttpException("Invalid group ID: $id");
            }
        } else {
            $blg = new BuyLineGroup();
        }

        // Populate the event with the form data
        $blg->title = $this->request->getBodyParam('title');
        $blg->description = $this->request->getBodyParam('description');
        $blg->buyLineIds = $this->request->getBodyParam('buyLineIds');


        // Try to save it
        if (!Craft::$app->elements->saveElement($blg)) {
            if ($this->request->acceptsJson) {
                return $this->asJson(['errors' => $blg->getErrors()]);
            }

            $this->setFailFlash("Couldn't save Buy Line Group.");

            // Send the group back to the edit action
            Craft::$app->urlManager->setRouteParams([
                'blg' => $blg,
            ]);
            return null;
        }

        if ($this->request->acceptsJson) {
            return $this->asJson(['success' => true]);
        }

        $this->setSuccessFlash("Buy Line Group \"$blg->title\" saved.");
        return $this->redirectToPostedUrl($blg);
    }

    public function actionDelete(?int $id = null, ?BuyLineGroup $blg = null): Response
    {
        // Ensure the user has permission to delete buy line group
        $this->requirePermission('delete-buy-line-groups');

        if (!$blg && !$id) {
            // get group ID from body params if not passed directly
            $id = $this->request->getBodyParam('id');

            if (!$id) {
                throw new BadRequestHttpException("A user ID is required");
            }
        }

        $blg = $blg ?? BuyLineGroup::find()->id($id)->one();
        if (!$blg) {
            throw new BadRequestHttpException("Invalid buy line group ID: $id");
        }


        // Try to delete it
        if (!Craft::$app->elements->deleteElement($blg) ) {
            if ($this->request->acceptsJson) {
                return $this->asJson(['errors' => $blg->getErrors()]);
            }

            $this->setFailFlash('Couldn’t delete buy line group.');

            // Send the buy line group back to the edit action
            Craft::$app->urlManager->setRouteParams([
                'id' => $blg->id,
            ]);
            return $this->redirectToPostedUrl();
        }


        return $this->redirectToPostedUrl($blg);
    }
}
