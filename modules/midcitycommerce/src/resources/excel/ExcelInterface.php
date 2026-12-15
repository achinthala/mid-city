<?php

namespace modules\midcitycommerce\resources\excel;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

interface ExcelInterface
{
    /**
     * @return array
     */
    public function title(): string;

    /**
     * @return array
     */
    public function iterator(): iterable;

    /**
     * @return array
     */
    public function headings(): array;

    /**
     * @return array
     */
    public function map(mixed $row): array;

    /**
     * @return void
     */
    public function afterSheet(Worksheet &$sheet);

}
