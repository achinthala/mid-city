<?php

namespace modules\customapi\resources;

use modules\customapi\elements\Product;
use modules\customeraccounts\elements\ProductGroup;
use modules\midcitycommerce\resources\excel\ExcelInterface;
use modules\midcitycommerce\resources\excel\WithColumnFormats;
use modules\midcitycommerce\resources\excel\WithColumnWidths;
use modules\eclipse\services\ProductsService;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class ProductGroupExport implements ExcelInterface, WithColumnWidths, WithColumnFormats
{
    protected $productGroup;
    protected $lines;
    protected $prices;

    public function __construct(ProductGroup $productGroup)
    {
        $this->productGroup = $productGroup;
        $this->lines = $productGroup->lines;


        $productIds = [];
        foreach( $productGroup->lines as $row ) {
            $productIds[$row->productId] = true;
        }

        // load prices
        $ps = new ProductsService();
        $productData = $ps->loadProducts( array_keys( $productIds ), ['price']);

        // map prices to associative array
        $this->prices = [];
        foreach ($productData as $prod) {
            if (!$prod['productId']) continue;
            $this->prices[$prod['productId']] = $prod['price'];
        }
    }

    // /**
    //  * Set custom chunk size
    //  */
    // public function chunkSize(): int
    // {
    //     return 1000;
    // }

    /**
     * Return iterator
     * @return mixed
     */
    public function iterator(): iterable
    {
        return $this->lines;
    }

    /**
     * Set Title
     * @return string
     */
    public function title(): string
    {
        return 'Product Group';
    }

    public function headings(): array
    {
        return [
            'A' => 'Group Name',
            'B' => 'Product ID',
            'C' => 'Product Name',
            'D' => 'Qty',
            'E' => 'Uom',
            'F' => 'Price',
            'G' => 'Spec Sheet'
        ];
    }

    /**
     * Mapping cells
     */
    public function map($row): array
    {
        // find spec sheet
        $specsheetUrl = null;
        $item = Product::find()->id($row->itemId)->one();
        foreach( $item?->documents->all() ?? [] as $doc ) {
            $file = $doc->file->one();
            if (!$file) continue;

            // find 'specification sheet' first
            if ( strtolower($doc->label) == 'specification sheet' ) {
                $specsheetUrl = $file->url;
                break;
            }

            //if url is set, we only need to override if we find an exact match of 'specification sheet'
            if ($specsheetUrl) continue;

            if ( str_contains( strtolower($doc->label), 'spec' ) ) {
                $specsheetUrl = $file->url;
                break;
            }
        }
        // if still no matches, just take the first document
        if (!$specsheetUrl) {
            $specsheetUrl = $item?->documents->one()?->file->one()?->url ?? null;
        }



        return [
            'A' => $this->productGroup->name,
            'B' => $item?->productId,
            'C' => $item?->titleOverride ?? $item?->title,
            'D' => $row->qty,
            'E' => $row->unit,
            'F' => $this->prices[$item?->productId ?? 'not_found'] ?? null,
            'G' => $specsheetUrl
        ];
    }

    /**
     * Set Column Widths
     */
    public function columnWidths(): array
    {
        return [
            'A' => 12,
            'B' => 10,
            'C' => 50,
            'D' => 5,
            'F' => 10,
        ];
    }

    /**
     * Set Column Formats
     */
    public function columnFormats(): array
    {
        return [
            'F' => NumberFormat::FORMAT_CURRENCY_USD
        ];
    }

    public function afterSheet(Worksheet &$sheet)
    {
        $sheet->getStyle('1:1')->getFont()->setBold(true);
    }
}
