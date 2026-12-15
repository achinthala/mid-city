<?php

namespace modules\customapi\services;

use craft\db\Query;
use craft\elements\Entry;
use craft\helpers\Db;
use modules\customapi\records\ProductSpecification;
use yii\base\Component;


/**
 *  Product Specification Index Service
 */
class ProductSpecificationIndexService extends Component
{
    const MAX_SIZE = 500;

    /**
     * Test whether a key in the product specs index supports multiple values
     * @param   string  $str
     * @return  bool
     */
    public static function keyIsPlural(string $str): bool
    {
        return str_starts_with($str, '_');
    }

    public function updateIndexForProduct(Entry $product)
    {

        // remove existing records
        ProductSpecification::deleteAll([
            'elementId' => $product->id
        ]);

        // loop through specifications
        foreach ($product->specifications as $row) {
            // do not count empty rows
            if (empty($row['name']) || empty($row['value'])) continue;
            if (!$product->enabled) continue; //remove statuses for disabled elements

            // we need to create a new record
            $specificationRecord = new ProductSpecification([
                'elementId' => $product->id,
                'attribute' => $row['name'],
                'value' => substr($row['value'], 0, self::MAX_SIZE),
            ]);

            $specificationRecord->save(false);
        }

        // process search sizes field
        $searchSizes = explode(",", $product->searchSizes);

        // check title for search sizes, and merge array (only get unique values)
        $titleSearchSizes = $this->findAndParseSearchSizes("$product->title $product->titleOverride", true);
        $searchSizes = array_merge( $searchSizes, $titleSearchSizes );
        $searchSizes = array_values( array_unique($searchSizes) );

        $formattedSizes = [];
        foreach ($searchSizes as $size) {
            // standardize size
            $size = strtolower($size);
            $size = str_replace(" ", "", $size);
            $size = str_replace(["inches", "inch", "in"], '"', $size);
            $size = str_replace(["feet", "foot", "ft"], "'", $size);

            //==== replace .5, .25, or .75 with fraction ====//
            // start of string
            $size = preg_replace("/^0?\.5/", "1/2", $size);
            $size = preg_replace("/^0?\.25/", "1/4", $size);
            $size = preg_replace("/^0?\.75/", "3/4", $size);

            // not start of string
            $size = str_replace(".5", "-1/2", $size);
            $size = str_replace(".25", "-1/4", $size);
            $size = str_replace(".75", "-3/4", $size);
            //================================================//

            $size = substr($size, 0, self::MAX_SIZE);

            if (in_array($size, $formattedSizes)) continue;

            $formattedSizes[] = $size;
            $sizeIndex = count($formattedSizes);

            // we need to create a new record
            $specificationRecord = new ProductSpecification([
                'elementId' => $product->id,
                'attribute' => "_search_size_$sizeIndex",
                'value' => $size,
            ]);
            $specificationRecord->save();
        }


        // process product type field
        $typeIndex = 1;
        foreach ($product->productType->all() as $cat) {
            if ($cat->children->count()) continue;

            // we need to create a new record
            $specificationRecord = new ProductSpecification([
                'elementId' => $product->id,
                'attribute' => "_product_type_$typeIndex",
                'value' => $cat->id,
            ]);
            $specificationRecord->save();

            $typeIndex++;
        }
    }

    /**
     * @param   int[]   $ids
     * @param   array   $searches
     */
    public function filterProductIdsBySpecs(array $ids, array $searches)
    {

        $productIdsQuery = (new Query())
            ->select('DISTINCT(entries.id)')
            ->from('{{%entries}} entries')
            ->innerJoin('{{%mc_product_specification_index}} psi', 'psi.elementId = entries.id')
            ->where(['IN', 'psi.elementId', $ids]);

        if (!empty($searches)) {
            $this->applySpecSearchesToQuery($searches, $productIdsQuery);
        }

        return $productIdsQuery->column();
    }

    /**
     * @param   int[]   $ids
     * @param   array   $filters
     * @param   array  $searches   optional - key value pairs where key is the search param, and value is an associative array with keys for the searched values
     */
    public function getFilterCounts(array $ids, array $filters, array $searches = [])
    {

        if (empty($searches)) {
            return $this->querySpecsIndex($ids, $filters);
        }


        $counts = [];
        foreach ($filters as $filter) {
            $thisFilterSearch = $searches;
            unset($thisFilterSearch[$filter]);

            $counts = array_merge(
                $counts,
                $this->querySpecsIndex($ids, [$filter], $thisFilterSearch)
            );
        }



        return $counts;
    }

    /**
     * @param   int[]   $ids
     * @param   array   $filters
     * @param   array   $searches   optional - search by spec key-value pairs in the index
     */
    private function querySpecsIndex(array $ids, array $filters, array $searches = [])
    {
        // Build the main query to retrieve product IDs based on the search criteria
        $productIdsQuery = (new Query())
            ->select('DISTINCT(entries.id)')
            ->from('{{%entries}} entries')
            ->innerJoin('{{%mc_product_specification_index}} psi', 'psi.elementId = entries.id')
            ->where(['IN', 'psi.elementId', $ids]);

        if (!empty($searches)) {
            $this->applySpecSearchesToQuery($searches, $productIdsQuery);
        }

        // Build a subquery to get counts for each specification value
        $subQuery = (new Query())
            ->select(['psi.attribute AS spec_key', 'psi.value AS spec_value', 'COUNT(psi.elementId) AS productCount'])
            ->from('{{%mc_product_specification_index}} psi')
            ->where(['in', 'psi.elementId', $productIdsQuery])
            ->andWhere(['in', 'psi.attribute', $filters])
            ->groupBy(['spec_key', 'spec_value']);

        // Complete query to get counts for each specification value
        $counts = (new Query())
            ->select(['spec_key', 'spec_value', 'productCount'])
            ->from(['subquery' => $subQuery])
            ->groupBy(['spec_key', 'spec_value'])
            ->orderBy(['spec_key' => SORT_ASC, 'spec_value' => SORT_ASC])
            ->all();


        return $counts;
    }

    /**
     * Like QuerySpecIndex, but specifically for _product_type query
     * @param   int[]   $ids
     * @param   array   $searches   optional - search by spec key-value pairs in the index
     */
    public function getProductTypeCounts(array $ids, array $searches = [])
    {

        // Build the main query to retrieve product IDs based on the search criteria
        $productIdsQuery = (new Query())
            ->select('DISTINCT(entries.id)')
            ->from('{{%entries}} entries')
            ->innerJoin('{{%mc_product_specification_index}} psi', 'psi.elementId = entries.id')
            ->where(['IN', 'psi.elementId', $ids]);

        if (!empty($searches)) {
            $this->applySpecSearchesToQuery($searches, $productIdsQuery);
        }

        // Build a subquery to get counts for each specification value
        $subQuery = (new Query())
            ->select(['psi.value AS spec_value', 'COUNT(psi.elementId) AS productCount'])
            ->from('{{%mc_product_specification_index}} psi')
            ->where(['in', 'psi.elementId', $productIdsQuery])
            ->andWhere(['like', 'psi.attribute', '_product_type_'])
            ->groupBy('spec_value');

        // Complete query to get counts for each specification value
        $counts = (new Query())
            ->select(['spec_value', 'productCount'])
            ->from(['subquery' => $subQuery])
            ->groupBy('spec_value')
            ->orderBy(['spec_value' => SORT_ASC])
            ->all();

        return $counts;
    }


    /**
     * Take a string of text, find any matching size values, and sanitize
     * @param   string  $str
     * @param   bool    $strict     default = false
     * @return  array
     */
    public function findAndParseSearchSizes(string $str, bool $strict = false): array {
        $str = strtolower($str);
        $values = [];

        // find dimensions pattern ex: 2" x 4, and split apart
        // digits(") spaces x spaces digits("), optional additional x and digits(") group
        $pattern = "/\d+[\d\"\'\/\-]*\s*x\s*\d+[\d\"\'\/\-]*(?:\s*x\s*\d+\"\'?)?/i";
        preg_match_all($pattern, $str, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $str = str_replace($match[0], " ", $str);

            $parts = explode("x", $match[0]);

            foreach($parts as $part) {
                $size = str_replace(" ", "", $part);
                if (!str_contains($size, "'") && !str_contains($size, '"')) {
                    $size .= '"';
                }
                $values[] = $size;
            }
        }

        $pattern = "/(\d+\-?\d*\/\d+|\d+\.?\d*)(?:|\d|\.|\/|\.|\-)*\s*(?:\"|in|\'|foot|feet|ft)/i";
        if (!$strict) {
            // require ",'in',', foot, feet, or ft after number
            $pattern = str_replace("/i", "?/i", $pattern);
        }
        preg_match_all($pattern, $str, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            if (empty($match[1]) || empty($match[0])) continue;

            $val = $match[1];

            //==== replace .5, .25, or .75 with fraction ====//
            // start of string
            $val = preg_replace("/^0?\.5/", "1/2", $val);
            $val = preg_replace("/^0?\.25/", "1/4", $val);
            $val = preg_replace("/^0?\.75/", "3/4", $val);

            // not start of string
            $val = preg_replace("/\.5$/", "-1/2", $val);
            $val = preg_replace("/\.25$/", "-1/4", $val);
            $val = preg_replace("/\.75$/", "-3/4", $val);
            //================================================//

            if (
                str_contains( $match[0], 'ft' )
                || str_contains( $match[0], 'foot' )
                || str_contains( $match[0], 'feet' )
                || str_contains( $match[0], "'" )
            ) {
                $values[] = "$val'";
            } else {
                $values[] = "$val\"";
            }
        }


        // check for #x
        $pattern = "/(?<=\s|^)#\d+\b/";

        preg_match_all($pattern, $str, $matches);
        foreach ($matches as $match) {
            if (empty($match[0])) continue;
            $values[] = $match[0];
        }

        return $values;
    }


    private function applySpecSearchesToQuery(array $searches, Query &$query)
    {
        foreach ($searches as $attr => $values) {
            $subQuery = (new Query())
                ->select('elementId')
                ->from('{{%mc_product_specification_index}} i')
                ->where(['i.attribute' => $attr])
                ->andWhere(['IN', 'i.value', $values]);

            // $productIdsQuery->andWhere($searchQuery);
            $query->andWhere(['IN', 'elementId', $subQuery]);
        }
    }
}
