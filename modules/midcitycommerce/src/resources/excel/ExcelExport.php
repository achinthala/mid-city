<?php

namespace modules\midcitycommerce\resources\excel;

use Craft;
use craft\web\Response;
use modules\midcitycommerce\resources\excel\ExcelInterface;
use modules\midcitycommerce\resources\excel\WithColumnWidths;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ExcelExport
{

    /**
     * @var ExcelInterface export
     */
    protected ExcelInterface $exportData;

    /**
     * @var Spreadsheet spreadsheet
     */
    protected Spreadsheet $spreadsheet;

    /**
     * @var Worksheet sheet
     */
    protected Worksheet $sheet;

    /**
     * @var integer nextRow
     */
    private $nextRow = 1;


    public function __construct(ExcelInterface $exportData)
    {
        $this->exportData = $exportData;

        $this->spreadsheet = new Spreadsheet();
        $this->sheet = $this->spreadsheet->getActiveSheet();

        $this->generate();
    }

    public function prepareResponse(): string {
        error_log('preparing export...');
        // Set the appropriate headers
        $response = Craft::$app->getResponse();
        $response->getHeaders()->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->getHeaders()->set('Content-Disposition', 'attachment;filename="' . $this->exportData->title() . '.xlsx"');
        $response->getHeaders()->set('Cache-Control', 'max-age=0');

        // Create a writer object and output the spreadsheet to the response
        $writer = new Xlsx($this->spreadsheet);
        $uniqueName = uniqid();
        $filepath = Craft::getAlias("@storage/" . $uniqueName . ".xlsx");

        $writer->save($filepath);

        return "$filepath";
    }


    private function generate() {
        $this->_setInformationRows();
        $this->_setHeaders();
        $this->_setCellValues();
        $this->_setFormatting();
        $this->_afterSheet();
    }

    private function _setInformationRows() {
        if (!$this->exportData instanceof WithInformationRows) return;

        $rows = $this->exportData->informationRows();
        foreach ($rows as $row) {
            foreach($row as $key => $value) {
                $col = '';
                $key+=1;
                while($key > 0) {
                    $remainder = ($key - 1)%26;
                    $letter = chr( ord('A') + ($remainder) );
                    $col = $letter . $col;
                    $key = (int)(($key - $remainder) / 26);
                }
                $coordinate = $col . $this->nextRow;
                $this->sheet->setCellValue($coordinate, $value);
            }

            $this->nextRow++;
        }

        // leave extra space after rows
        $this->nextRow++;

    }

    private function _setHeaders() {
        $headers = $this->exportData->headings();
        foreach($headers as $col => $value) {
            $this->sheet->setCellValue($col . $this->nextRow, $value);
        }
        $this->nextRow++;
    }

    private function _setCellValues() {
        
        foreach( $this->exportData->iterator() as $row ) {
            $values = $this->exportData->map($row);

            foreach($values as $col => $value) {
                $this->sheet->setCellValue($col . $this->nextRow, $value);
            }

            $this->nextRow++;
        }
    }

    private function _setFormatting() {
        if ($this->exportData instanceof WithColumnWidths) {
            $widths = $this->exportData->columnWidths();

            foreach ($widths as $col => $width) {
                $this->sheet->getColumnDimension($col)->setWidth($width);
            }
        }

        if ($this->exportData instanceof WithColumnFormats) {
            $widths = $this->exportData->columnFormats();

            foreach ($widths as $col => $format) {
                $this->sheet->getStyle($col)
                    ->getNumberFormat()
                    ->setFormatCode($format);
            }
        }
    }

    private function _afterSheet() {
        $this->exportData->afterSheet($this->sheet);
    }
}
