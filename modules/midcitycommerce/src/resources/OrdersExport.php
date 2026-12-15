<?php

namespace modules\midcitycommerce\resources;

use Carbon\Carbon;
use modules\midcitycommerce\resources\excel\ExcelInterface;
use modules\midcitycommerce\resources\excel\WithColumnFormats;
use modules\midcitycommerce\resources\excel\WithColumnWidths;
use modules\eclipse\services\ProductsService;
use modules\midcitycommerce\helpers\UserHelper;
use modules\midcitycommerce\resources\excel\WithInformationRows;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use yii\web\Request;

class OrdersExport implements ExcelInterface, WithColumnWidths, WithColumnFormats, WithInformationRows
{
    protected array $orders;
    protected Request $request;


    private $_informationRows;

    public function __construct(array $orders, Request $request)
    {
        $this->orders = $orders;
        $this->request = $request;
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
        return $this->orders;
    }

    /**
     * Set Title
     * @return string
     */
    public function title(): string
    {
        return 'Orders';
    }

    public function informationRows(): array
    {
        if (!$this->_informationRows) {
            $user = UserHelper::authUser();
            $account = $user->customerAccount->one();
    
            $createdAfter = $this->request->getQueryParam('createdAfter');
            $createdBefore = $this->request->getQueryParam('createdBefore');
    
            $fromDate = $createdAfter ? (Carbon::parse($createdAfter)->format('M d, Y')) : '';
            $toDate = $createdBefore ? (Carbon::parse($createdBefore)->format('M d, Y')) : '';
    
            $this->_informationRows = [
                ['Order History'],
                ['Customer:', $account->title],
                ['Address', $account->billingAddress->formatted],
                ['Phone', ''],
                ['From:', $fromDate],
                ['To:', $toDate],
            ];
        }

        return $this->_informationRows;

    }

    public function headings(): array
    {
        return [
            'A' => 'Date',
            'B' => 'Ref/Infoice #',
            'C' => 'PO #',
            'D' => 'Amount',
            'E' => 'Status',
            'F' => 'Ship Date',
        ];
    }

    /**
     * Mapping cells
     */
    public function map($row): array
    {

        return [
            'A' => $row->orderDate?->format("M d, Y"),
            'B' => $row->refNumber,
            'C' => $row->poNumber,
            'D' => $row->total,
            'E' => $row->orderStatusName,
            'F' => $row->shipDate?->format("M d, Y"),
        ];
    }

    /**
     * Set Column Widths
     */
    public function columnWidths(): array
    {
        return [
            'A' => 12,
            'B' => 15,
            'C' => 26,
            'D' => 12,
            'E' => 18,
            'F' => 12,
        ];
    }

    /**
     * Set Column Formats
     */
    public function columnFormats(): array
    {
        return [
            'A' => NumberFormat::FORMAT_DATE_DDMMYYYY,
            'C' => NumberFormat::FORMAT_TEXT,
            'D' => NumberFormat::FORMAT_CURRENCY_USD,
            'F' => NumberFormat::FORMAT_DATE_DDMMYYYY,
        ];
    }

    public function afterSheet(Worksheet &$sheet)
    {
        // leave extra space for information rows

        $row = count($this->informationRows()) + 2;

        $sheet->getStyle($row . ":" . $row)->getFont()->setBold(true);
    }
}
