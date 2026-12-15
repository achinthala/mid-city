<?php

namespace modules\algoliasearch\controllers;

use Craft;
use craft\web\Controller;
use modules\algoliasearch\models\Settings;
use yii\web\Response;

/**
 * Settings Controller
 */
class SettingsController extends Controller
{
    /**
     * Show settings page
     * 
     * @return Response
     */
    public function actionIndex(): Response
    {
        $this->requireAdmin();

        $module = Craft::$app->getModule('algolia-search');
        $settingsService = $module->settings;
        $settings = $settingsService->getSettings();

        return $this->renderTemplate('algolia-search/settings/index', [
            'settings' => $settings,
            'fullPageForm' => true,
            'selectedSubnavItem' => 'settings',
        ]);
    }

    /**
     * Save settings
     * 
     * @return Response|null
     */
    public function actionSave(): ?Response
    {
        $this->requireAdmin();
        $this->requirePostRequest();

        $module = Craft::$app->getModule('algolia-search');
        $settingsService = $module->settings;

        $settings = new Settings();
        $settings->enabled = (bool)$this->request->getBodyParam('enabled', true);
        $settings->enableFallback = (bool)$this->request->getBodyParam('enableFallback', true);
        $suggestedLimit = $this->request->getBodyParam('suggestedProductsLimit', 10);
        $settings->suggestedProductsLimit = is_numeric($suggestedLimit) ? (int) $suggestedLimit : 10;

        $instantSearchSortBy = $this->request->getBodyParam('instantSearchSortBy', '');
        $settings->instantSearchSortBy = is_string($instantSearchSortBy) ? trim($instantSearchSortBy) : '';

        $instantSearchFacetLabels = $this->request->getBodyParam('instantSearchFacetLabels', '');
        $settings->instantSearchFacetLabels = is_string($instantSearchFacetLabels) ? trim($instantSearchFacetLabels) : '';
        $settings->instantSearchCategoryPreferredLayout = (bool) $this->request->getBodyParam('instantSearchCategoryPreferredLayout', false);

        // Handle textarea data (one index name per line)
        $customIndexNamesInput = $this->request->getBodyParam('customIndexNames', '');
        $customIndexNames = [];
        if (!empty($customIndexNamesInput)) {
            // Split by newlines and filter out empty lines
            $lines = explode("\n", $customIndexNamesInput);
            foreach ($lines as $line) {
                $line = trim($line);
                if (!empty($line)) {
                    $customIndexNames[] = $line;
                }
            }
        }
        $settings->customIndexNames = $customIndexNames;

        $settings->recommendEnabled = (bool) $this->request->getBodyParam('recommendEnabled', false);
        $settings->recommendModelLookingSimilar = (bool) $this->request->getBodyParam('recommendModelLookingSimilar', false);
        $settings->recommendModelRelatedProducts = (bool) $this->request->getBodyParam('recommendModelRelatedProducts', false);
        $settings->recommendModelBoughtTogether = (bool) $this->request->getBodyParam('recommendModelBoughtTogether', false);
        $recommendMax = $this->request->getBodyParam('recommendMaxResults', 8);
        $settings->recommendMaxResults = is_numeric($recommendMax) ? (int) $recommendMax : 8;

        $tLsTitle = $this->request->getBodyParam('recommendTitleLookingSimilar', '');
        $settings->recommendTitleLookingSimilar = is_string($tLsTitle) ? trim($tLsTitle) : '';
        $tRpTitle = $this->request->getBodyParam('recommendTitleRelatedProducts', '');
        $settings->recommendTitleRelatedProducts = is_string($tRpTitle) ? trim($tRpTitle) : '';
        $tBtTitle = $this->request->getBodyParam('recommendTitleBoughtTogether', '');
        $settings->recommendTitleBoughtTogether = is_string($tBtTitle) ? trim($tBtTitle) : '';

        if (!$settingsService->saveSettings($settings)) {
            $this->setFailFlash('Couldn\'t save settings.');
            Craft::$app->getUrlManager()->setRouteParams([
                'settings' => $settings,
            ]);
            return null;
        }

        $this->setSuccessFlash('Settings saved.');
        return $this->redirectToPostedUrl();
    }
}
