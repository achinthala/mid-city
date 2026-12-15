<?php

namespace modules\customapi\services;

use craft\base\Component;

/**
 * 
 */
class SearchService extends Component
{

    // note - this may be called after stemming
    protected $rules = [
        [
            'search' => [' for ', ' with '],
            'replace' => ' '
        ],
        [
            'condition' => ['pipe', 'nippl'],
            'search' => 'pipe',
            'replace' => ''
        ],
        [
            'search' => ['black nipple ', 'black nippl ', 'black nip '],
            'replace' => ' sbnip '
        ],
        [
            'search' => 'waterheat',
            'replace' => 'water heat'
        ],
        [
            'search' => ['horsepower', 'horsepow'],
            'replace' => 'hp',
        ],
        [
            'condition' => 'hp',
            'preg_replace' => [
                '/(\d+(?:\/\d+))\s*(hp)/i',
                '$1$2 OR "$1 $2"'
            ]
        ],
        [
            'search' => ['galvanized', 'galvan'],
            'search_word' => 'glv',
            'replace' => 'galv',
        ],
        [
            'search_word' => 'gallon',
            'replace' => 'gal',
            'preg_replace' => [
                '/(\d+[\/\-\d\.]+)\s*gal\b/',
                '$1gal OR "$1 gal" -galv'
            ]
        ],
        [
            'preg_replace' => [
                '/\b(antifreez|anti-freez)e?\b/i',
                'antifreeze OR anti-freeze'
            ]
        ],
        [
            'search' => 'slipn',
            'replace' => 'slip n'
        ],
        [
            'search_word' => 'flex',
            'replace' => '*flex'
        ],

        /**
         * TODO
         * this is really inconsistent in the db. ex:
         *  3-1/2TON (273406)
         *  3.5 Ton (416964)
         *  2.0T (384680) - also has 2T so this is found
         *  2T (468893)
         */
        [
            'preg_replace' => [
                '/\b(\d+(?:\.\d+)?)\s*ton\b/',
                '"$1 ton" OR $1t'
            ]
        ],
        [
            'search' => ['mother board', 'motherboard'],
            'replace' => '"circuit board" OR "mother board"'
        ],
        [
            'search' => ['locknut ', 'lock nut '],
            'replace' => 'locknut OR "lock nut" '
        ],
        [
            'search_word' => 'plastic',
            'replace' => 'plastic OR pvc'
        ],
        [
            'search_word' => 'rx-11',
            'replace' => 'rx11'
        ],
        [
            'search_word' => 'rag',
            'replace' => 'rag OR cloth OR towel'
        ],
        [
            'search_word' => 'pvc',
            'replace' => 'pvc OR *pvc'
        ],
        [
            // TODO - S40, sch 40, sch40, sch.40
            // test - 4" sch 80 cpvc pipe
            //      ^^ works with S80
            'preg_replace' => [
                '/schedule?\s*(\d+)\b/',
                's$1'
            ]
        ],
        [
            'search' => '°',
            'replace' => 'deg',
        ],
        [
            'preg_replace' => [
                '/(\d+)\s?(deg(?:ree?)?)\b/',
                '$1deg OR "$1 deg"'
            ]
        ],
        [
            // TEST remove once we refactor search algorithm
            'condition' => 'spiral',
            'preg_replace' => [
                '/(?:elbow\s)|(?:angle\s)|(?:angl\s)/',
                'elbow OR angle '
            ]
        ],

        // multiple dimensions: ex. 2x4x3
        [
            // 3
            'preg_replace' => [
                '/\b(\d[\d\-\/]*)x(\d[\d\-\/]*)x(\d[\d\-\/]*)\b/',
                '$1x$2x$3 OR "$1 x $2 x $3"'
            ]
        ],
        [
            // 2
            'preg_replace' => [
                '/\b(\d[\d\-\/]*)x(\d[\d\-\/]*)\b/',
                '$1x$2 OR $2x$1 OR "$1 x $2"'
            ]
        ],
        [
            'condition' => 'bidet',
            'search_word' => 'toilet',
            'replace' => ''
        ],

        [
            // TEST remove once we refactor search algorithm
            'condition' => 'hard',
            'search_word' => 'pipe',
            'replace' => 'pipe OR tube'
        ],
        [
            'search_word' => 'mega press',
            'replace' => 'megapress'
        ],
        [
            'search' => 'bandsaw',
            'replace' => 'band saw'
        ],
        [
            'search' => 'pro press',
            'replace' => 'propress'
        ],
        [
            // TEST remove once we refactor search algorithm
            'search' => ['shut off', 'shutoff'],
            'replace' => '"shut off" OR "stop valve"'
        ],
        [
            'search' => ['backup ', 'back up '],
            'replace' => 'backup OR "back up" '
        ],
        [
            // test and remove once we have custom spell checker integration
            'search_word' => 'oaty',
            'replace' => 'oatey'
        ],

        [
            'preg_replace' => [
                '/\b(\w+\swire)\b/',
                '$1 OR "$1"'
            ]
        ],

        // id => inside diameter (size search?)
        // X Ton => "X Ton" OR XT

        [
            'search_word' => 'april air',
            'replace' => 'aprilaire'
        ],
        [
            'search_word' => 'hold rite',
            'replace' => 'holdrite'
        ],
        [
            'search_word' => 'field piec',
            'replace' => 'fieldpiece'
        ],
        [
            'search_word' => 'centro therm',
            'replace' => 'centrotherm'
        ],




// Type APRILAIRE instead of APRIL AIRE. 
// SETFAST instead of SET FAST. 
// HOLDRITE instead of HOLD RITE. 
// Type  FIELDPIECE instead of FIELD PIECE.
// Type CENTROTHERM instead of CENTRO THERM  

    ];


    /**
     * @param   string  $str
     * @return  string
     */
    public function replaceTerms(string $str): string
    {
        $str = preg_replace("/\s+/", " ", $str);

        // keep a space on either side for word boundary tests
        $str = " $str ";

        foreach ($this->rules as $rule) {
            if (!$this->checkCondition($str, $rule)) continue;

            if (isset($rule['search']) && isset($rule['replace'])) {
                $str = str_ireplace($rule['search'], $rule['replace'], $str);
            }

            // Using this setting will only replace the provided text matching the exact word
            if (isset($rule['search_word']) && isset($rule['replace'])) {
                $word = $rule['search_word'];
                $str = preg_replace("/\b$word\b/i", $rule['replace'], $str);
            }

            if (isset($rule['preg_replace']) && count($rule['preg_replace']) >= 2) {
                $str = preg_replace($rule['preg_replace'][0], $rule['preg_replace'][1], $str);
            }

            // we may end up with extra spaces:
            $str = preg_replace("/\s+/", " ", $str);
        }

        $str = trim($str);

        return $str;
    }

    /**
     * @var string  $str    the string to compare
     * @var array   $rule   The rule to check. Should have a property 'condition' which is a string to search for, or an array of strings. Default for array is 'and', can set 'or' as first one to check for any. No condition means 'true' 
     * @return bool
     */
    private function checkCondition(string $str, mixed $rule): bool
    {
        $condition = $rule['condition'] ?? null;
        if (!$condition) return true;

        $str = strtolower($str);

        if (is_string($condition)) {
            return str_contains($str, $condition);
        } elseif (is_array($condition) && count($condition) > 0) {
            if (strtolower($condition[0]) == 'or') {
                foreach ($condition as $val) {
                    $val = strtolower($val);
                    if ($val != 'or' && str_contains($str, $val)) return true;
                }
            } else {
                foreach ($condition as $val) {
                    $val = strtolower($val);
                    if (!str_contains($str, $val)) return false;
                }
                return true;
            }
        } elseif (is_bool($condition)) {
            return $condition;
        }

        return false;
    }
}