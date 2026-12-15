<?php

namespace modules\customapi\services;

use Carbon\Carbon;
use craft\elements\Category;
use yii\base\Component;


/**
 *  Product Category Service
 */
class ProductCategoryService extends Component
{

    private $_categories = null;
    private $_categories_sorted = null;

    /**
     * Get all product categories and map results
     */
    public function getCategories(): array {
        if (!$this->_categories) {

            $categories = Category::find()
                ->group('productType')
                // ->select(['elements.id', 'elements_sites.uri', 'groupId', 'slug', 'title', 'productCategoryDescription'])
                ->cache()
                ->all();
    
            $results = array_map(function($cat) {
                return [
                    'id' => $cat->id,
                    'url' => $cat->getUrl(),
                    'slug' => $cat->slug,
                    'title' => $cat->title,
                    'description' => $cat->productCategoryDescription ?? "",
                ];
            }, $categories);

            $this->_categories = $results;
        }
        
        return $this->_categories;
    }

    public function getSortedCategories(): object {
        
        if (!$this->_categories_sorted) {

            $results = (object)[];

            foreach($this->getCategories() as $category) {
                $results->{$category['id']} = $category;
            }

            $this->_categories_sorted = $results;
        }

        return $this->_categories_sorted;

    }

    /**
     * Get all product categories, structure by keywords
     */
    public function getKeywordData(): array {
        // $startTime = Carbon::now();
        // error_log( "0ms - before get categories");

        $categories = $this->getCategories();
        // error_log( Carbon::now()->diffInMilliseconds($startTime) . "ms - got categories");

        $data = [];

        foreach ($categories as $cat) {
            $title_keywords = explode(" ", $cat['title']);
            $desc_keywords = explode(" ", $cat['description']);

            foreach($title_keywords as $keyword) {
                if (!$keyword) continue;
                $keyword = strtolower($keyword);
                if (!isset($data[$keyword])) $data[$keyword] = [];
                if (!isset($data[$keyword][$cat['id']])) $data[$keyword][$cat['id']] = 0;
                $data[$keyword][$cat['id']] += 5;
            }
            foreach($desc_keywords as $keyword) {
                if (!$keyword) continue;
                $keyword = strtolower($keyword);
                if (!isset($data[$keyword])) $data[$keyword] = [];
                if (!isset($data[$keyword][$cat['id']])) $data[$keyword][$cat['id']] = 0;
                $data[$keyword][$cat['id']] += 1;
            }
        }
        // error_log( Carbon::now()->diffInMilliseconds($startTime) . "ms - sorted data");

        return $data;
    }

}