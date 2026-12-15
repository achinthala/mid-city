<?php
namespace modules\midcitycommerce\exporters;

use craft\base\ElementExporter;
use craft\elements\db\ElementQueryInterface;
use craft\helpers\Db;
use Override;

class ProductCustomExport extends ElementExporter
{

    #[Override]
	public static function displayName(): string
    {
        return 'Mid-City Products';
    }

    #[Override]
    public function export(ElementQueryInterface $query): mixed
    {
        $results = [];

        foreach(Db::each($query) as $element) {
            $results[] = [
                'ID' => $element->id,
                'MC#' => $element->productId,
                'Enabled' => $element->enabled ? "Yes":"No",
                'Non-Stock' => $element->isNonStock ? "NON-STOCK" : "",
                'Manufacturer' => $element->manufacturer,
                'Model Number' => $element->modelNumber,
                'Model Number Additional' => $element->modelNumberAdditional,
                'UPC' => $element->upc,
                'Buy Line ID' => $element->buyLineId,
                'Description' => $element->description,
                'imageUrl' => $element->productFeaturedImage->one()?->url,
            ];
        }

        return $results;
    }
    
}
?>