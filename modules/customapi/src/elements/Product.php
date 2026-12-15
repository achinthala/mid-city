<?php

    namespace modules\customapi\elements;

    use Craft;
    use craft\base\Element;
    use craft\elements\Entry;
    use craft\helpers\Cp;
    use craft\helpers\Html;
    use craft\models\Section;
    use modules\customapi\elements\db\ProductQuery;
    use modules\eclipse\services\ProductsService;

    /**
     *  @property-read  string $displayTitle  includes name, email, and phone
     */
    class Product extends Entry {

        const DEFAULT_UOMS = [
            [
                'unit' => 'ea',
                'qty' => 1
            ]
        ];

        // ==================================================== //
        // ================== Static Methods ================== //
        // ==================================================== //

        /**
         * Get the section ID for products
         * @return  Section|null
         */
        public static function getProductSection(): ?Section {
            return Craft::$app->entries->getSectionByHandle('products');
        }

        /**
         * Compare whether an element is a product
         * @param   Element $element
         * @return  bool
         */
        public static function isProduct(Element $element): bool {
            if (!$element instanceof Entry) return false;

            return $element->sectionId == self::getProductSection()?->id;
        }

        /**
         * @inheritdoc
         * @return ProductQuery The newly created [[ProductQuery]] instance.
         */
        public static function find(): ProductQuery
        {
            return new ProductQuery(static::class);
        }

        /**
         * Hook to filter available pricingUnits. Call this instead of $product->pricingUnits wherever possible
         * @param   Entry|Product   $product
         * @param   string          $unit   optional filter parameter
         * @return  array
         */
        public static function getAvailablePricingUnits(Entry $product, ?string $unit = null): array {

            if ( !self::isProduct($product) ) throw new \Error("Invalid section - only callable for products");
            if (!$product->pricingUnits) throw new \Exception('The product must have a pricingUnits field');

            $pricingUnits = $unit
                ? $product->pricingUnits->unit($unit)->all()
                : $product->pricingUnits->all();
            

            //----- APPLY FILTER LOGIC HERE -----//
            if (count($pricingUnits) > 1) {
                $pricingUnits = array_filter($pricingUnits, function($unit) {
    
                    // apply any filters here
                    if ($unit['qty'] == 1 && in_array( $unit['unit'], ['bx', 'BX', 'box'] ) ) return false;
    
                    return true;
                });
            }

            //-----------------------------------//

            return $pricingUnits ?: self::DEFAULT_UOMS;
        }

        /**
         * Shortcut for Product::getAvailablePricingUnits()[0]
         * Call this instead of $product->pricingUnits->one() wherever possible
         * @param   Entry|Product   $product
         * @param   string          $unit   optional filter parameter
         */
        public static function getFirstAvailablePricingUnit(Entry $product, ?string $unit = null) {
            return self::getAvailablePricingUnits($product, $unit)[0] ?? self::DEFAULT_UOMS[0];
        }

        /**
         * @var Element $product    takes a product as an explicit Product or generic craft Element
         * @var ?string $uomName    optional - if not supplied, a default uom will be selected
         * @return array
         */
        public static function getUomByName(Element $product, ?string $uomName = null): array {

            $selectedUom = null;

            if ($uomName) {
                foreach( self::getAvailablePricingUnits($product) as $uomLine) {
                    if ($uomLine['unit'] == $uomName) {
                        $selectedUom = $uomLine;
                        break;
                    }
                }
            }

            if (!$selectedUom) $selectedUom = self::getFirstAvailablePricingUnit($product);

            return [
                'um' => $selectedUom['unit'],
                'qty' => $selectedUom['qty'],
                'increment' => $selectedUom['increment'] ?? 1,
            ];            
        }

        /**
         * Check if a product is nonStock AND out of stock
         * 
         * @param   Entry   $product
         * @return  bool
         */
        public static function isNotStocked(Entry $product): bool {
            if (!self::isProduct($product)) throw new \Error("Invalid entry - only callable for products");

            if (!$product->isNonStock) return false;

            $ps = new ProductsService();
            $stock = ($ps->loadProducts([$product->productId], ['qty']))[0];

            return $stock['total'] < 1;
        }

        /**
         * Returns the product status field HTML for the sidebar.
         * 
         * @return  string
         */
        public static function productStatusFieldHtml(Entry $product): string {
            if ( !self::isProduct($product) ) return '';

            $field = Cp::lightswitchFieldHtml([
                'fieldClass' => "product-status-field",
                'id' => 'product-status',
                'label' => Craft::t('site', 'Non-Stock'),
                'name' => 'fields[isNonStock]',
                'on' => $product->isNonStock,
                'disabled' => $product->getIsRevision(),
                'status' => $product->getAttributeStatus('isNonStock'),
            ]);

            $html = Html::beginTag('fieldset') .
                // Html::tag('legend', Craft::t('app', 'Stock Status'), ['class' => 'h6']) .
                Html::tag('div', $field, ['class' => 'meta']) .
                Html::endTag('fieldset');

            return $html;
        }


        // ==================================================== //
        // ================== Public Methods ================== //
        // ==================================================== //


        /**
         * @inheritdoc
         */
        public function __construct($config = [])
        {
            $section = self::getProductSection();

            // set default product parameters within entry properties
            $config['sectionId'] = $section?->id;
            if (empty($config['typeId'])) {
                $config['typeId'] = $section?->entryTypes[0]?->id;
            }
            // default slug should be the product id
            if (empty($config['slug']) && !empty($config['productId'])) {
                $config['slug'] = $config['productId'];
            }

            parent::__construct($config);
        }


        /**
         * Pass the unit price for a single unit (ea or ft), and get an array of price values for each uom
         * @param   float   $price
         * @return  array
         */
        public function getPricesForUoms(float $price) {
            // todo apply this function to product details page as well
            // todo figure out how to map this to product groups
            $uoms = self::getAvailablePricingUnits($this);
            $prices = [];

            foreach ($uoms as $uom) {
                // price calculation method - update and extract to service when we have a discount structure
                $prices[$uom['unit']] = $price * $uom['qty'];
            }

            return $prices;
        }


        public function getDisplayTitle() {
            return $this->titleOverride ?? $this->title;
        }
    }