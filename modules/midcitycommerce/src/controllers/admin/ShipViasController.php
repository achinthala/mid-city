<?php

namespace modules\midcitycommerce\controllers\admin;

use Craft;
use craft\web\Response;
use craft\web\Controller;
use modules\midcitycommerce\elements\ShipVia;
use yii\web\BadRequestHttpException;

class ShipViasController extends Controller
{
    const SUB_NAV = 'ship-vias';

    // Properties
    // =========================================================================
    // protected array|bool|int $allowAnonymous = ['create'];


    // Public Methods
    // =========================================================================

    public function actionIndex()
    {
        return $this->renderTemplate('commerce/ship-vias/_index', [
            'selectedSubnavItem' => self::SUB_NAV,
        ]);
    }

    /**
     * @param ?int      $id         id of the shipVia element
     * @param ?ShipVia  $shipVia    Ship Via Element
     */
    public function actionEdit(?int $id = null, ?ShipVia $shipVia = null)
    {

        // Ensure the user has permission to save customer accounts
        $this->requirePermission('manage-ship-vias');

        if (!$shipVia) {
            // Are we editing an existing ship via?
            if ($id) {
                $shipVia = ShipVia::find()->id($id)->one();
                if (!$shipVia) {
                    throw new BadRequestHttpException("Invalid ship via ID: $id");
                }
            } else {
                // We're creating a new ship via
                $shipVia = new ShipVia();
            }
        }

        return $this->renderTemplate('commerce/ship-vias/_edit', [
            'shipVia' => $shipVia,
            'isNew' => !$shipVia->id,
            'selectedSubnavItem' => self::SUB_NAV,
        ]);
    }


    public function actionSave(): ?Response
    {
        // Ensure the user has permission to save events
        $this->requirePermission('manage-ship-vias');

        $id = $this->request->getBodyParam('id');

        if ($id) {
            $shipVia = ShipVia::find()->id($id)->one();
            if (!$shipVia) {
                throw new BadRequestHttpException("Invalid ship via ID: $id");
            }
        } else {
            $shipVia = new ShipVia();
        }

        // Populate the event with the form data
        $shipVia->title = $this->request->getBodyParam('title');
        $shipVia->setFieldValuesFromRequest('fields');


        // Try to save it
        if (!Craft::$app->elements->saveElement($shipVia)) {
            if ($this->request->acceptsJson) {
                return $this->asJson(['errors' => $shipVia->getErrors()]);
            }

            $this->setFailFlash("Couldn't save Ship Via.");

            // Send the Customer Account back to the edit action
            Craft::$app->urlManager->setRouteParams([
                'shipVia' => $shipVia,
            ]);
            return null;
        }

        if ($this->request->acceptsJson) {
            return $this->asJson(['success' => true]);
        }

        $this->setSuccessFlash("Ship Via \"$shipVia->title\" saved.");
        return $this->redirectToPostedUrl($shipVia);
    }

    public function actionDelete(?int $id = null, ?ShipVia $shipVia = null): Response
    {
        // Ensure the user has permission to delete ship via
        $this->requirePermission('manage-ship-vias');

        if (!$shipVia && !$id) {
            // get shipvia ID from body params if not passed directly
            $id = $this->request->getBodyParam('id');

            if (!$id) {
                throw new BadRequestHttpException("A Ship Via ID is required");
            }
        }

        $shipVia = $shipVia ?? ShipVia::find()->id($id)->one();
        if (!$shipVia) {
            throw new BadRequestHttpException("Invalid Ship Via ID: $id");
        }


        // Try to delete it
        if (!Craft::$app->elements->deleteElement($shipVia) ) {
            if ($this->request->acceptsJson) {
                return $this->asJson(['errors' => $shipVia->getErrors()]);
            }

            $this->setFailFlash('Couldn’t delete Ship Via.');

            // Send the Ship Via back to the edit action
            Craft::$app->urlManager->setRouteParams([
                'shipVia' => $shipVia,
            ]);
            return null;
        }


        return $this->redirectToPostedUrl($shipVia);
    }
}
