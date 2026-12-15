<?php

namespace modules\midcitycommerce\resources\excel;


interface WithColumnWidths
{
    /**
     * @return array
     */
    public function columnWidths(): array;
}
