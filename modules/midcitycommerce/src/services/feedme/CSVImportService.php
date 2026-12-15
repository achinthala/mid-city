<?php

namespace modules\midcitycommerce\services\feedme;

use Craft;
use craft\base\Component;
use craft\elements\Category;
use craft\elements\Entry;
use craft\elements\User;
use craft\feedme\events\FeedProcessEvent;
use craft\feedme\queue\jobs\FeedImport;
use craft\feedme\services\Process;
use craft\helpers\Queue;
use craft\helpers\UrlHelper;
use modules\customapi\elements\Product;
use modules\customeraccounts\elements\CustomerAccount;
use modules\midcitycommerce\elements\NewUser;
use modules\midcitycommerce\elements\ProductPermissionTag;
use modules\midcitycommerce\services\SuppliSsoSyncService;
use yii\base\Event;

class CSVImportService extends Component
{

    const DELIMETER = '-|-';

    const PAGINATION_LIMIT = 250;


    const EXPORT_DATA_SPEC_FIELDS = [
        'FEATURESBENEFITS' => 'Product Features',
        'ADDITIONAL_INFORMATION' => 'Additional Information',
        'UNILOG_STANDARD_APPROVALS' => 'Standards/Approvals',
        'UNILOG_APPLICATION' => 'Application',
        'UNILOG_ALTERNATE_PART_NUMBER_1' => 'Alternate Part Number 1',
        'UNILOG_ALTERNATE_PART_NUMBER_2' => 'Alternate Part Number 2',
        'UNILOG_UNSPSC' => 'UNSPSC',
        // 'UNILOG_WARRANTY' => 'Warranty', // this is handled by copying onto warranty_att to not create duplicates
        'SM_BRAND' => 'Brand',
        'SM_PROP_65_WARNING' => 'Prop 65 Warning',
    ];
    const EXPORT_DATA_HIDDEN_SPEC_FIELDS = [
        'MANUFACTURER_NAME' => 'Manufacturer',
        'SEARCH_SIZE_ATT' => 'Search Size'
    ];

    const VALID_IMAGE_FILETYPES = ['jpg', 'jpeg', 'png', 'gif'];

    const FEATURED_IMAGE_FIELD_HANDLE = 'SM_MAIN_IMAGE';
    const FEATURED_IMAGE_FIELDS = ['PRODUCT_IMAGE_1', 'FULL_SIZE_IMAGE_1', 'IMAGE', 'SM_MAIN_IMAGE'];

    const DOC_CREATOR_FIELD = 'APP_DOC';
    const EXPORT_DATA_DOCUMENT_FIELDS = [
        'MFR_SELL_SHEET' => 'Sell Sheet',
        'APP_DOC' => 'Application Doc', //!!!!!
        'DOC_CATALOG' => 'Catalog',
        'CATALOG__PAGESS' => 'Catalog Page(s)',
        'GENERIC_MFR_CATALOG_DOC' => 'Generic Manufacturer Catalog', //!!!!!
        'INSTALLATION_INSTRUCTIONS' => 'Installation Instructions',
        'DOC_INSTALLATION_SHEET' => 'Installation Sheet',
        'DOC_INSTRUCTIONINSTALLATION_MANUAL' => 'Instruction/Installation Manual',
        'DOC_SPECIFICATION_SHEET' => 'Specification Sheet',
        'DELTA_SPEC_SHEET_ASSET_REFERENCE_NAME' => 'Spec Sheet',
        'ADDITIONAL_SPECIFICATION_SHEET' => 'Additional Specification Sheet', //!!!!!
        'DOC_WARRANTY_INFORMATION' => 'Warranty Information',
        'DELTA_PARTS_DIAGRAM_ASSET_REFERENCE_NAME' => 'Parts Diagram',

        'OTHER_DOCUMENT_1' => 'Other Document 1', //!!!!!
        'OTHER_DOCUMENT_2' => 'Other Document 2', //!!!!!
        'OTHER_DOCUMENT_3' => 'Other Document 3', //!!!!!
        // submital !!!!!
    ];

    // ordered from the highest parent
    const CATEGORY_FIELDS = [
        'UNILOG_CATEGORY_NAME_LEVEL_1',
        'UNILOG_CATEGORY_NAME_LEVEL_2',
        'UNILOG_CATEGORY_NAME_LEVEL_3',
        'UNILOG_CATEGORY_NAME_LEVEL_4',
    ];


    // Product Certification Mapping
    const PROD_CERT_TAGS = [
        'luxaire' => 'Luxaire',
        'n' => 'Napoleon',
        'refrigerant' => 'Refrigerant',
        'upgdeal' => 'UPG Deal',
        'york' => 'York',

        // 'dealer' => 
        // 'dealer2' => 
        'lux' => 'Luxaire',
        'refrig' => 'Refrigerant',
        'upg' => 'UPG Deal',
        'yor' => 'York',
    ];

    /**
     * @var ?CategoryGroup $productTypeGroup
     */
    public $productTypeGroup;


    /**
     * @var ?array $productDocumentationLabels
     */
    public $productDocumentationLabels;


    public function __construct(array $config = [])
    {

        $this->productTypeGroup = Craft::$app->getCategories()->getGroupByHandle('productType');

        parent::__construct($config);
    }

    public function loadEventHandlers()
    {

        // CSV Pagination
        Event::on(Process::class, Process::EVENT_AFTER_PROCESS_FEED, function (FeedProcessEvent $event) {
            if (!$this->isCsvImport($event)) return;

            $limit = self::PAGINATION_LIMIT;
            $url = $event->feed['feedUrl'];

            // $next = str_replace('@storage/feeds/product-import-chunks', '', $url);
            preg_match("/(\d+).csv$/", $url, $matches);

            // no pagination
            if (!count($matches)) return;

            $step = $matches[1] + 1;

            if ($step > $limit) return;

            $next = preg_replace("/\d+.csv$/", "$step.csv", $url);

            // if the feed provides a root relative URL, make it whole again based on the feed.
            if ($next && UrlHelper::isRootRelativeUrl($next)) {
                $next = UrlHelper::hostInfo($event->feed['feedUrl']) . $next;
            }

            error_log('automatically running next import: ' . $next);

            // start new feed

            // 2049 priority will place the feed import AFTER search index updates, to help avoid these from building up too big
            $event->feed['feedUrl'] = $next;
            Queue::push(new FeedImport([
                'feed' => $event->feed,
            ]), 2049);
            // FeedMe::getInstance()->queue->push();
        });

        Event::on(Process::class, Process::EVENT_STEP_BEFORE_PARSE_CONTENT, function (FeedProcessEvent $event) {
            if (!$this->isCsvImport($event)) return;

            $elementType = get_class($event->element);
            if (Product::isProduct($event->element)) {

                $this->mapImages($event);
                $this->createDocuments($event);
                $this->createCategories($event);
                $this->createSearchSizeAttribute($event);

                // ensure that the title field is populated
                if (!$event->feedData['PROD_DESC']) {
                    $event->feedData['PROD_DESC'] = 'Untitled';
                }

                // handle warranty duplicate
                if (isset($event->feedData['UNILOG_WARRANTY']) && isset($event->feedData['WARRANTY_ATT'])) {
                    $event->feedData['WARRANTY_ATT'] = $event->feedData['UNILOG_WARRANTY'];
                }
            } elseif ($elementType == Category::class) {

                // // set featured image based on first populated field
                // $event->feedData[self::FEATURED_IMAGE_FIELD_HANDLE] = array_reduce(self::FEATURED_IMAGE_FIELDS, function($val, $field) use ($event) {
                //     if ($val) return $val;
                //     if (!empty($event->feedData[$field])) {
                //         return $this->applyImageFileType($event->feedData[$field]);
                //     }
                //     return null;
                // }, null);

            } elseif ($elementType == CustomerAccount::class) {
                $this->splitPermissionTags($event);
            }
        });
        Event::on(Process::class, Process::EVENT_STEP_BEFORE_ELEMENT_SAVE, function (FeedProcessEvent $event) {
            if (!$this->isCsvImport($event)) return;

            if (Product::isProduct($event->element)) {
                $this->_beforeSaveProduct($event);
            }
        });
        Event::on(Process::class, Process::EVENT_STEP_AFTER_ELEMENT_SAVE, function (FeedProcessEvent $event) {
            if (!$this->isCsvImport($event)) return;

            $elementType = get_class($event->element);
            if ($elementType == User::class) {
                $this->_afterSaveUser($event);
            }
        });
    }


    /**
     * Check whether the feed process event should be allowed for this service
     * @param   FeedProcessEvent    $event
     * @return  bool
     */
    public function isCsvImport(FeedProcessEvent $event): bool
    {
        return str_ends_with($event->feed['feedUrl'], '.csv');
    }


    //========== PRIVATE METHODS ==========//

    /**
     * Pass event as parameter - will be updated as reference
     * Should only be called when $event->element is of type "Entry" and section "Product"
     * @param   FeedProcessEvent    $event
     */
    private function _beforeSaveProduct(FeedProcessEvent &$event): void
    {

        // Ensure we are dealing with a PRODUCT
        if (!Product::isProduct($event->element)) return;

        $data = $this->parseProductFields($event);
        $event->element->setFieldValue('specifications', $data->specifications);

        // remove featured image from images list
        $this->skipFeaturedImage($event);


        // Product Highlights
        if (isset($event->feedData['SM_FEATBENEFITS'])) {
            $highlights = $event->feedData['SM_FEATBENEFITS'];
            $highlights = preg_replace("/(?<=[^\\\\]),/", self::DELIMETER, $highlights);
            $highlights = preg_replace("/\\\\,/", ",", $highlights);

            $highlights = explode(self::DELIMETER, $highlights);

            $highlightsArr = [];
            foreach ($highlights as $highlight) {
                if (!$highlight) continue;

                $highlightsArr[] = [
                    'type' => 'highlight',
                    'enabled' => true,
                    'fields' => [
                        'highlight' => $highlight
                    ]
                ];
            }

            $event->element->setFieldValue('productHighlights', $highlightsArr);
        }

        // Documentation
        if (isset($event->feedData[self::DOC_CREATOR_FIELD])) {

            // get all created documents
            $documents = $event->element->documentCreator->all();
            $matrixData = [];

            foreach ($documents as $doc) {
                // find label
                $label = $this->productDocumentationLabels[$doc['filename']] ?? null;

                $matrixData[] = [
                    'type' => 'document',
                    'enabled' => true,
                    'fields' => [
                        'label' => $label ?? 'Document',
                        'file' => [$doc['id']]
                    ]
                ];
            }

            // save matrix data
            $event->element->setFieldValue('documents', $matrixData);

            // clear document creator field
            $event->element->setFieldValue('documentCreator', []);
        }

        // reset doc labels for next feed iteration
        $this->productDocumentationLabels = null;


        // import video
        $this->importVideo($event);


        // Product Certifications$event->element->productId);
        if (isset($event->feedData['MC_RESTRICTION'])) {
            $tagName = self::PROD_CERT_TAGS[strtolower($event->feedData['MC_RESTRICTION'])] ?? null;

            if ($tagName) {
                $tag = ProductPermissionTag::find()
                    ->title($tagName)
                    ->one();

                if ($tag) {
                    $event->element->setFieldValue('permissionTags', [$tag->id]);
                }
            }
        }
    }

    /**
     * Pass event as parameter - will be updated as reference
     * Should only be called when $event->element is of type "USER"
     * @param   FeedProcessEvent    $event
     */
    private function _afterSaveUser(FeedProcessEvent &$event): void
    {
        // Ensure we are dealing with a USER
        if (get_class($event->element) != User::class) return;

        $this->_applyUserPermissions($event);

        // set super user
        if (1 == ($event->feedData['SuperUser'] ?? null)) {

            // apply super user
            $customerAccount = $event->element->customerAccount->one();
            if (!$customerAccount) return;

            $customerAccount->setFieldValue('superUser', [$event->element->id]);
            Craft::$app->elements->saveElement($customerAccount);
        }
    }

    /**
     * Get user permissions from feed data
     * @param   FeedProcessEvent    $event
     * @return  array
     */
    private function _applyUserPermissions(FeedProcessEvent &$event): void
    {

        $user = $event->element;

        //User Permission Service
        $ups = Craft::$app->getUserPermissions();

        // $permissions = $ups->getPermissionsByUserId($user->id);
        // $permissions = array_unique(array_merge($permissions, NewUser::DEFAULT_NEW_USER_PERMISSIONS)); // ADD DEFAULT PERMISSIONS

        $shouldHaveInquiry = empty($event->feedData['Hide Acct Inq Button'])
            || strtolower($event->feedData['Hide Acct Inq Button']) != 'y';

        // Drop Suppli SSO first when inquiry is off, then write feed permissions
        // as direct checkboxes so removing the group does not wipe other access.
        $suppliSsoSync = new SuppliSsoSyncService();
        $suppliSsoSync->prepareForPermissionSave($user, $shouldHaveInquiry);

        $permissions = ['mcc:view-product-prices', 'mcc:submit-orders', 'mcc:view-order-history'];
        if ($shouldHaveInquiry) {
            $permissions[] = 'mcc:view-account-inquiry';
        }

        // removed on 9/15/23 - Brody does not trust the export data for this field, so include for all by default
        // if (empty($event->feedData['Hide Order History Button']) || strtolower($event->feedData['Hide Order History Button']) != 'y') {
        //     $permissions[] = 'mcc:view-order-history';
        // }

        $ups->saveUserPermissions($user->id, $permissions);
    }


    /**
     * Parse feed data and store variables based on which product field they should be assigned to
     * @param   FeedProcessEvent  $event
     * @return  object  
     */
    private function parseProductFields(FeedProcessEvent $event): object
    {

        $data = $event->feedData;

        $specifications = [];

        // $searchSize = $this->getSearchSize($event->feedData);
        // if ($searchSize) {
        //     $specifications[] = [
        //         'col1' => 'Search Size',
        //         'col2' => $searchSize,
        //         'col3' => true,
        //     ];
        // }

        foreach ($data as $key => $value) {
            if (!$value) continue;

            if (isset(self::EXPORT_DATA_SPEC_FIELDS[$key])) {

                $specifications[] = [
                    'col1' => self::EXPORT_DATA_SPEC_FIELDS[$key],
                    'col2' => $value,
                    'col3' => false,
                ];
            } elseif (isset(self::EXPORT_DATA_HIDDEN_SPEC_FIELDS[$key])) {

                $specifications[] = [
                    'col1' => self::EXPORT_DATA_HIDDEN_SPEC_FIELDS[$key],
                    'col2' => $value,
                    'col3' => true,
                ];
            } elseif (str_contains($key, 'KEYWORDS')) {
                $name = $this->sentanceCase($key);
                $value = str_replace(' ; ', ', ', $value);
                $value = str_ireplace(['webready', ' webready'], ['', ''], $value);

                $specifications[] = [
                    'col1' => $name,
                    'col2' => $value,
                    'col3' => true,
                ];
            } elseif (str_ends_with($key, '_ATT')) {

                // Remove _ATT from end of string
                $name = preg_replace('/_ATT$/', '', $key);

                $name = $this->sentanceCase($name);
                $name = str_replace("Btu", "BTU", $name);
                $name = str_replace("Hp", "HP", $name);
                $name = str_replace("Cfm", "CFM", $name);
                $name = str_replace("Upc", "UPC", $name);
                $name = str_replace("Afue", "AFUE", $name);

                $specifications[] = [
                    'col1' => $name,
                    'col2' => $value,
                    'col3' => false,
                ];
            } elseif (str_contains($key, 'IMAGE')) {
                // if (!Hash::get($event->feed['fieldMapping'][$key], 'attribute')) continue;
                // $value = $event->element->parseAttribute($data, $key, $event->feed['fieldMapping'][$key]);
            }
        }

        usort($specifications, fn($a, $b) => strcmp($a['col1'], $b['col1']));

        $parsedData = (object)[
            'specifications' => $specifications,
        ];

        return $parsedData;
    }

    /**
     * @param FeedProcessEvent  $event  process event passed by reference
     */
    private function createDocuments(FeedProcessEvent &$event)
    {

        $docs = [];
        $labels = [];
        foreach (self::EXPORT_DATA_DOCUMENT_FIELDS as $key => $label) {
            if (empty($event->feedData[$key])) continue;

            $filename = $event->feedData[$key];

            // use valid image filetypes and .pdf
            $pattern = '/\.(' . implode('|', array_merge(self::VALID_IMAGE_FILETYPES, ['pdf'])) . ')$/i';

            // If string doesn't end with a supported filetype, add .pdf
            if (!preg_match($pattern, $filename)) {
                // string does not end in a valid image filetype. Add .pdf to the end.
                $filename .= ".pdf";
            }

            // add to docs array
            $docs[] = $filename;

            // get future doc title
            $docTitle = $this->getDocTitleFromFilename($filename);

            if ($docTitle) {
                // add to labels array (will be referenced later in feed processing)
                $labels[$docTitle] = $label;
            }
        }

        // save data to doc_creator field (used for temp storage only)
        $event->feedData[self::DOC_CREATOR_FIELD] = join(self::DELIMETER, $docs);

        // keep track of labels, to apply to documents matrix later in feed processing
        $this->productDocumentationLabels = $labels;
    }


    /**
     * @param FeedProcessEvent $event   process event passed by reference
     */
    private function importVideo(FeedProcessEvent &$event)
    {
        if (empty($event->feedData['DOC_VIDEO_LINK'])) return;
        $videoUrl = $event->feedData['DOC_VIDEO_LINK'];

        $supportedProvider = str_contains($videoUrl, 'https://vimeo.com') || str_contains($videoUrl, 'https://youtube.com') || str_contains($videoUrl, 'https://youtu.be');

        // get all created documents
        $matrixData = [
            [
                'type' => 'video',
                'enabled' => true,
                'fields' => [
                    'label' => $supportedProvider ? null : "Video",
                    'videoUrl' => $videoUrl
                ]
            ]
        ];
        // save matrix data
        $event->element->setFieldValue('videos', $matrixData);
    }


    /**
     * @param FeedProcessEvent $event   process event passed by reference
     */
    private function mapImages(FeedProcessEvent &$event)
    {

        $images = [];

        foreach ($event->feedData as $key => $value) {
            if (!strlen($value)) continue;

            // key must contain the term "IMAGE"
            if (!str_contains($key, "IMAGE")) continue;

            // replace any small urls with larger ones
            $value = str_replace("/sm/", "/lg/", $value);
            $value = str_replace("/t_prod-thumb/", "/t_prod-detail/", $value);

            // some have encoded the colon in https:
            $value = str_replace("%3A", ":", $value);

            // sometimes there are multiple urls separated by ';'
            $values = explode(';', $value);

            // // ensure we have a supported filetype on the url
            // $newValue = $this->applyImageFileType($value);

            // // filename may be updated - re-sync with feedData
            // $event->feedData[$key] = $newValue;

            // // add to images array
            // $images[] = $newValue;

            // LOOP THROUGH EXPLODED VALUES (replaced with end() method)
            $newValues = [];
            foreach ($values as $val) {
                // remove conflated url test
                $val = preg_replace('/.*https:\/\//', 'https://', $val);

                // invalid image url
                if (str_contains($val, ".php")) continue;
                if (str_contains(strtolower($val), "https%3a")) continue;

                // ensure we have a supported filetype on the url
                $newValue = $this->applyImageFileType($val);

                // add to images array
                $images[] = $newValue;
                $newValues[] = $newValue;
            }

            // filename may be updated - re-sync with feedData
            $event->feedData[$key] = join(self::DELIMETER, $newValues);
        }

        // set featured image based on first populated field
        $event->feedData[self::FEATURED_IMAGE_FIELD_HANDLE] = array_reduce(self::FEATURED_IMAGE_FIELDS, function ($val, $field) use ($event) {
            if ($val) return $val;
            return $event->feedData[$field] ?? null;
        }, null);

        $event->feedData['IMAGE'] = join(self::DELIMETER, array_unique($images));
    }

    /**
     * skip featured image duplicate in product images
     * @param   FeedProcessEvent $event   process event passed by reference
     * @param   string           $field   element field name to apply skipping logic
     */
    private function skipFeaturedImage(FeedProcessEvent &$event, string $field = 'productImages')
    {
        // find featured image
        $featuredImage = $event->element->productFeaturedImage->one();
        if (!$featuredImage) return;

        // get list of images
        $images = $event->element->{$field}->ids();

        // filter out product featured image ID
        $images = array_values(array_filter($images, function ($img) use ($featuredImage) {
            return $img != $featuredImage->id;
        }));

        // save filtered image list
        $event->element->setFieldValue($field, $images);
    }

    /**
     * Create nested categories (if not existant) from feed data
     * @param FeedProcessEvent $event   process event passed by reference
     */
    private function createCategories(FeedProcessEvent &$event)
    {

        // the first category should have no parent
        $parent = null;
        foreach (self::CATEGORY_FIELDS as $key) {
            // load category name from data
            $categoryName = $event->feedData[$key];

            // no category - end foreach loop
            if (!$categoryName) break;

            // look for existing category and cache results
            $category = Category::find()
                ->group($this->productTypeGroup)
                ->title($categoryName)
                ->cache()
                ->one();

            if (!$category) {

                // create new category
                $category = new Category([
                    'title' => $categoryName,
                    'groupId' => $this->productTypeGroup?->id,
                ]);

                if ($parent) {
                    $category->setParent($parent);
                }

                // save new category
                Craft::$app->elements->saveElement($category);
            };

            // store category as the parent for the next iteration
            $parent = $category;
        }
    }

    /**
     * Create new "SEARCH_SIZE_ATT" field, used for generic size searches
     * @param FeedProcessEvent $event   process event passed by reference
     * @return ?string  the value set to search_size_att
     */
    private function createSearchSizeAttribute(FeedProcessEvent &$event): ?string
    {
        // priority list of size attributes to find:
        $sizeAttributes = [
            'SIZE_A_ATT',
            'SIZE_ATT',
            'FITTING_SIZE_ATT',
            'FLANGE_OUTSIDE_DIAMETER_ATT',
            'NOMINAL_PIPE_SIZE_ATT',
            'PIPE_SIZE_ATT',
            'SM_PVF_SIZE', //COMMA SEPARATED
        ];

        foreach ($sizeAttributes as $key) {
            $searchSize = $event->feedData[$key] ?? false;
            if (!$searchSize) continue;

            // SM_PVF_SIZE
            // if more than one comma - skip
            if (substr_count($searchSize, ',') > 1) continue;
            // if one comma - concat
            $searchSize = str_replace(',', '', $searchSize);

            // go lowercase
            $searchSize = strtolower($searchSize);

            // split by "x", take first
            $searchSize = explode('x', $searchSize)[0];

            // TODO regex method to get standardized size
            $searchSize = str_replace(['in', 'inch', 'ft'], ["\"", "\"", "'"], $searchSize);
            $searchSize = preg_replace("/[a-zA-Z|\s]/", '', $searchSize); // remove all letters and whitespace

            // if size string is now empty, continue
            if (!$searchSize) continue;

            if (preg_match("/[\d]$/", $searchSize)) {
                // ends with digit - add unit '"' for inches
                $searchSize .= '"';
            }

            // Success! Set the search_size_att, and exit loop
            $event->feedData['SEARCH_SIZE_ATT'] = $searchSize;
            break;
        }

        return $event->feedData['SEARCH_SIZE_ATT'] ?? null;
    }


    /**
     * Replaces underscores with spaces, then converts all caps to sentance case
     * @param   string  $str    A string formatted in all caps with underscores (typically a column/key from export data)
     * @return  string          Returns the formatted string
     */
    private function sentanceCase(string $str): string
    {

        // Replace underscores with spaces
        $result = str_replace('_', ' ', $str);

        // Convert all caps to lower case
        $result = strtolower($result);
        $result = ucwords($result);

        return $result;
    }

    /**
     * @param   string  $filename   apply '.jpg' at the end of the string, if a supported filetype isn't already there.
     * @return  string
     */
    private function applyImageFileType(string $filename)
    {
        // Create a regular expression to match the file extension
        $pattern = '/\.(' . implode('|', self::VALID_IMAGE_FILETYPES) . ')$/i';

        // Test if the string matches the pattern
        if (!preg_match($pattern, $filename)) {
            // string does not end in a valid image filetype. Add .jpg to the end.
            $filename .= ".jpg";
        }

        return $filename;
    }

    /**
     * @param   string  $filename
     * @return  ?string
     */
    private function getDocTitleFromFilename(string $filename): ?string
    {
        $pattern = '/[^\/]+$/';
        preg_match($pattern, $filename, $matches);

        return $matches[0] ?? null;
    }


    /**
     * Split permission tag search by matching tags
     * @param FeedProcessEvent $event   process event passed by reference
     */
    private function splitPermissionTags(FeedProcessEvent &$event): void
    {
        if (empty($event->feedData['PRODCERT'])) return;

        $matches = [];
        foreach (self::PROD_CERT_TAGS as $key => $title) {
            if (str_contains(strtolower($event->feedData['PRODCERT']), $key)) {
                $matches[] = $title;
            }
        }

        $event->feedData['PRODCERT'] = join(self::DELIMETER, $matches);
    }

    // /**
    //  * Find and standardize the base size attribute for the item from supplied data
    //  * @param   array   $feedData
    //  * @return  ?string
    //  */
    // private function getSearchSize(array $feedData): ?string
    // {
    //     // get Size A Att or-> Size Att
    //     $data = $feedData['SIZE_A_ATT'] ?: $feedData['SIZE_ATT'] ?: null;
    //     // TODO add discharge size or suction size? Check if I have another list of options somewhere
    //     if (!$data) return null;

    //     // replace " inch" with " (case insensitive)
    //     $size = str_ireplace('inch', '" ', $data);
    //     $size = str_ireplace(["feet", "ft"], "' ", $data);

    //     // how to handle " to " or "up to" or "round to oval"?

    //     // get all numbers, [-/"],
    //     // match numbers at beginning, then optional group "-#/#", optional space, and optional [" or ']
    //     $regex = '/^\d+(?:\-\d+\/\d+)*\s?[\"\']?/';
    //     preg_match($regex, $size, $matches);

    //     // TODO need units!!

    //     if (!count($matches)) return null;

    //     return str_replace(" ", "", $matches[0]);
    // }
}
