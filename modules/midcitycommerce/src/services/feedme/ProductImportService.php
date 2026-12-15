<?php

namespace modules\midcitycommerce\services\feedme;

use craft\base\Component;
use craft\feedme\events\FeedDataEvent;
use craft\feedme\events\FeedProcessEvent;
use craft\feedme\services\DataTypes;
use craft\feedme\services\Process;
use modules\customapi\elements\Product;
use modules\customapi\services\ProductsService;
use yii\base\Event;

/**
 */

class ProductImportService extends Component {

    /**
     * Set up Feed Process Event hooks
     */
    public function loadEventHandlers() {

        // Process lines, generations, order data
        Event::on(
            Process::class,
            Process::EVENT_STEP_BEFORE_ELEMENT_SAVE,
            function(FeedProcessEvent $event) {
                if (!$this->isProductImport($event)) return;

                $this->_importEclipseKeywords($event);
                $this->_assignProductCategories($event);
                $this->_checkProductStatusId($event);
            }
        );


        // Process subsitute product IDs and map to a comma-separated string

        // include json option for lines / generations
        Event::on(DataTypes::class, DataTypes::EVENT_AFTER_PARSE_FEED, function(FeedDataEvent $event) {
            $this->_encodeNestedData($event);
        });
        

    }


    /**
     * Check whether the feed process event should be allowed for this service
     * @param   FeedProcessEvent    $event
     * @return  bool
     */
    public function isProductImport(FeedProcessEvent $event): bool {
        return Product::isProduct($event->element);
    }


    /**
     * @param   FeedProcessEvent $event
     */
    private function _importEclipseKeywords(FeedProcessEvent &$event) {

        $newKeywords = $event->feedData['keywords'] ?? '';
        if (!$newKeywords) return;


        // split and filter empty keywords
        $newKeywords = explode(",", $newKeywords);
        $newKeywords = array_filter($newKeywords, function($kw) {
            $kw = trim($kw);
            if (empty($kw)) return false;
            if (strtolower($kw) == 'webready') return false;
            return true;
        });

        if (empty($newKeywords)) return;


        // This is the starting basis for our final keywords results
        $keywords = $event->element->keywords;

        // remove PDD keyword from original field - we do want to replace this.
        // same pattern as in ProductsService->updateProductType, plus (remove last space if present)
        $pattern = "/(?<=\s|^)PDD[1-9][^\s]*\s?/i";
        $keywords = preg_replace($pattern, "", $keywords);

        // only add words if not already in keywords field
        foreach($newKeywords as $word) {
            // sanitize incoming word
            $word = preg_replace("/\s\s+/", " ", $word);
            $word = trim($word);
            
            // add if it does not already exist
            if (!str_contains(strtolower($keywords), strtolower($word))) $keywords .= " $word";
        }

        // Apply final keywords string
        $event->element->keywords = trim($keywords);
    }

    /**
     * @param   FeedProcessEvent $event
     */
    private function _assignProductCategories(FeedProcessEvent &$event) {
        if (!$event->element->keywords) return;

        $ps = new ProductsService();
        $ps->updateProductType($event->element);
    }

    /**
     * Check a products productStatusId from eclipse, and update its enabled status accordingly.
     * Purge items (status ID 7) will be disabled and noted in revision notes.
     * @param   FeedProcessEvent $event
     */
    private function _checkProductStatusId(FeedProcessEvent &$event) {
        if (!isset($event->feedData['productStatusId'])) return;

        $statusId = $event->feedData['productStatusId'];

        switch ($statusId) {
            case 7:
                // Status = Purge
                if ($event->element->enabled) {
                    // Disable element
                    $event->element->enabled = false;
                    
                    // mention purge status in revision notes.
                    $event->element->revisionNotes = ($event->element->revisionNotes ?? '') . 'Status set to Purge.';
                }

                break;
            default:
                // Do nothing for other status IDs
                break;
        };

    }


    /**
     * Encode line item and generation data as JSON
     * @param   FeedDataEvent    $event
     */
    private function _encodeNestedData(FeedDataEvent &$event) {

        // set comma-separated substitue product ids
        if (isset($event->response['data'][0]['substitutes'])) {

            $event->response['data'] = array_map(function($result) {
                $substitutes = $result['substitutes'] ?? [];

                // map product id only
                $ids = array_map(fn($sub) => $sub['substituteProductId'] ?? null, $substitutes);

                // only unique and not-null values
                $ids = array_unique($ids);
                $ids = array_filter($ids, fn($x) => !!$x);

                // convert to comma-separated list
                $resultString = join(', ', $ids);

                $result['substituteProductIds'] = $resultString ?? null;
                return $result;
            }, $event->response['data']);

        }

        // set nonstock true/false based on productStatusId
        if (isset($event->response['data'][0]['productStatusId'])) {

            $event->response['data'] = array_map(
                function($result) {
                    $result['isNonStock'] = $result['productStatusId'] == 2 ? 1 : 0;
                    return $result;
                },
                $event->response['data']
            );
        }
    }
}
