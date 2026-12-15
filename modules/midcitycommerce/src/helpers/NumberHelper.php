<?php
    
namespace modules\midcitycommerce\helpers;


class NumberHelper {

    public static function convertFractionToDecimal($fraction) {
        // not a fraction
        if (strpos($fraction, '/') === false) return null;

        list($numerator, $denominator) = explode('/', $fraction);

        if (!is_numeric($numerator) || !is_numeric($denominator)) return null;
        if ($denominator == 0) return null;

        return floatval($numerator) / floatval($denominator);
    }
}