<?php

namespace modules\midcitycommerce\services;

use Craft;
use yii\base\Component;


/**
 *  @property-read  Entry   defaultBranch   get the default branch if no applicable branch is found
 */
class TaxRateService extends Component
{

    /***** OTHER CONSTS *****/
    const STATE_TAX_RATES = [
        "AL" => .04,
        "AK" => 0,
        "AZ" => .056,
        "AR" => .065,
        "CA" => .0725,
        "CO" => .029,
        "CT" => .0635,
        "DE" => 0,
        "DC" => .06,
        "FL" => .06,
        "GA" => .04,
        "HI" => .04,
        "ID" => .06,
        "IL" => .0625,
        "IN" => .07,
        "IA" => .06,
        "KS" => .065,
        "KY" => .06,
        "LA" => .05,
        "ME" => .055,
        "MD" => .06,
        "MA" => .0625,
        "MI" => .06,
        "MN" => .06875,
        "MS" => .07,
        "MO" => .04225,
        "MT" => 0,
        "NE" => .055,
        "NV" => .0685,
        "NH" => 0,
        "NJ" => .06625,
        "NM" => .04875,
        "NY" => .04,
        "NC" => .0475,
        "ND" => .05,
        "OH" => .0575,
        "OK" => .045,
        "OR" => 0,
        "PA" => .06,
        "RI" => .07,
        "SC" => .06,
        "SD" => .042,
        "TN" => .07,
        "TX" => .0625,
        "UT" => .061,
        "VT" => .06,
        "VA" => .053,
        "WA" => .065,
        "WV" => .06,
        "WI" => .05,
        "WY" => .04,
    ];

    const COUNTRY_TAX_RATES = [
        'usa' => 0,
        'canada' => 0.05,
    ];

    const CITY_TAX_RATES = [
        'chicago' => 0.0125,
    ];

    const POSTAL_CODE_TAX_RATES = [
        // '60701' => 0.015,
        // '606*' => 0.0125,
    ];

    /**
     * Get total tax rate based on a supplied address array
     * @param   array   $address    Supported parameters include 'state', 'city', 'zip', and 'country'
     * @return  float
     */
    public function getTaxRate(array $address) {
        $totalTaxRate = 0;

        if (!empty($address['state'])) {
            $totalTaxRate += (self::STATE_TAX_RATES[$address['state']] ?? 0);
        }

        if (!empty($address['city'])) {
            $totalTaxRate += (self::CITY_TAX_RATES[strtolower($address['city'])] ?? 0);
        }

        if (!empty($address['country'])) {

            // standardize country
            $country = strtolower($address['country']);
            if (in_array($country, ['ca', 'can', 'canada'])) {
                $country = 'canada';
            } elseif (in_array($country, ['usa', 'us', 'united states'])) {
                $country = 'usa';
            }

            $totalTaxRate += (self::COUNTRY_TAX_RATES[$country] ?? 0);
        }

        // if zip code length is not 5, skip this step (incomplete, or Canada)
        if ( !empty($address['zip']) && strlen( (string)$address['zip'] ) == 5 ) {
            $zip = (string)$address['zip'];
            $zipTax = self::POSTAL_CODE_TAX_RATES[$zip] ?? self::POSTAL_CODE_TAX_RATES[substr($zip, 0, 3) . "*"] ?? 0;

            $totalTaxRate += $zipTax;
        }

        return $totalTaxRate;
    }
}