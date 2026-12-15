<?php

namespace modules\algoliasearch\models;

use craft\base\Model;

/**
 * Algolia Search Settings Model
 */
class Settings extends Model
{
    public bool $enabled = true;

    public bool $enableFallback = true;

    /**
     * @var array<int, string>|string
     */
    public array|string $customIndexNames = [];

    /**
     * InstantSearch `/search` sort dropdown: one option per line, `Label|algolia_index_name`.
     * Each index (after the first) must be a replica of your primary products index in Algolia
     * (Dashboard → Indices → primary index → Replicas). Example:
     *   Most relevant|my_products_index
     *   Title (A–Z)|my_products_index_title_asc
     *   MC#|my_products_index_productId_asc
     * Leave empty to show only the primary index (no sort UI).
     */
    public string $instantSearchSortBy = '';

    /**
     * InstantSearch `/search` facet sidebar titles: one mapping per line, `Display label|algolia_attribute`.
     * Facets themselves come from the Algolia index `attributesForFaceting`; this only overrides the heading
     * shown above each facet (and the searchable placeholder). Example:
     *   Brand|brand
     *   Category|category_label
     *   Size|searchSize
     * Leave blank to auto-generate labels from attribute names (e.g. category_label → Category Label).
     */
    public string $instantSearchFacetLabels = '';

    /**
     * Category facet presentation on InstantSearch `/search`.
     * When true, category uses a compact scrollable list layout (preferred mockup).
     * When false, uses the default InstantSearch refinement list styling.
     */
    public bool $instantSearchCategoryPreferredLayout = false;

    /**
     * How many products appear in the header search “Suggested Products” dropdown (autocomplete API).
     */
    public int $suggestedProductsLimit = 10;

    /**
     * Exposes GET api/recommendations (TrendyMinds Algolia credentials).
     */
    public bool $recommendEnabled = false;

    /**
     * Which Algolia Recommend models may be used. The API tries them in order:
     * looking-similar → related-products → bought-together (skip disabled ones).
     * Train each enabled model in Algolia Recommend → Models.
     */
    public bool $recommendModelLookingSimilar = false;

    public bool $recommendModelRelatedProducts = true;

    public bool $recommendModelBoughtTogether = false;

    /**
     * Max products returned by GET api/recommendations (1–30).
     */
    public int $recommendMaxResults = 8;

    /**
     * Optional carousel heading for storefront / API `blocks[].title`. Empty = use Algolia `model` id (e.g. `looking-similar`).
     */
    public string $recommendTitleLookingSimilar = '';

    public string $recommendTitleRelatedProducts = '';

    public string $recommendTitleBoughtTogether = '';

    /**
     * @return list<'looking-similar'|'related-products'|'bought-together'>
     */
    public function getEnabledRecommendModelsInTryOrder(): array
    {
        /** @var list<string> */
        $order = ['looking-similar', 'related-products', 'bought-together'];
        $enabled = [];
        if ($this->recommendModelLookingSimilar) {
            $enabled[] = 'looking-similar';
        }
        if ($this->recommendModelRelatedProducts) {
            $enabled[] = 'related-products';
        }
        if ($this->recommendModelBoughtTogether) {
            $enabled[] = 'bought-together';
        }

        return array_values(array_filter($order, static fn (string $m) => in_array($m, $enabled, true)));
    }

    /**
     * Storefront / JSON `title` for a Recommend model. Custom CP label, or Algolia model id if blank.
     */
    public function getRecommendBlockTitle(string $model): string
    {
        $raw = match ($model) {
            'looking-similar' => $this->recommendTitleLookingSimilar,
            'related-products' => $this->recommendTitleRelatedProducts,
            'bought-together' => $this->recommendTitleBoughtTogether,
            default => '',
        };
        $t = trim((string) $raw);

        return $t !== '' ? $t : $model;
    }

    /**
     * @inheritdoc
     */
    public function rules(): array
    {
        return [
            [['enabled', 'enableFallback', 'recommendEnabled', 'instantSearchCategoryPreferredLayout'], 'boolean'],
            [[
                'recommendModelLookingSimilar',
                'recommendModelRelatedProducts',
                'recommendModelBoughtTogether',
            ], 'boolean'],
            [['customIndexNames'], 'safe'],
            [['instantSearchSortBy', 'instantSearchFacetLabels'], 'string'],
            [['instantSearchSortBy', 'instantSearchFacetLabels'], 'trim'],
            [[
                'recommendTitleLookingSimilar',
                'recommendTitleRelatedProducts',
                'recommendTitleBoughtTogether',
            ], 'string'],
            [[
                'recommendTitleLookingSimilar',
                'recommendTitleRelatedProducts',
                'recommendTitleBoughtTogether',
            ], 'trim'],
            [['suggestedProductsLimit'], 'integer', 'min' => 1, 'max' => 50],
            [['recommendMaxResults'], 'integer', 'min' => 1, 'max' => 30],
        ];
    }

    /**
     * Algolia index handles from settings: one per line in the CP textarea, stored as a list.
     * Order is preserved — search tries the first index first, then the next, etc.
     *
     * @return list<string>
     */
    public function getCustomIndexNamesArray(): array
    {
        $raw = $this->customIndexNames;
        if ($raw === [] || $raw === '') {
            return [];
        }

        if (is_string($raw)) {
            $raw = str_replace(["\r\n", "\r"], "\n", $raw);

            return self::splitIndexLines($raw);
        }

        if (!is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $item) {
            if (!is_string($item)) {
                continue;
            }
            $item = str_replace(["\r\n", "\r"], "\n", $item);
            foreach (self::splitIndexLines($item) as $line) {
                $out[] = $line;
            }
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private static function splitIndexLines(string $text): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }

        // Newlines (CP textarea) or commas — normalize to separate index names
        $parts = preg_split('/[\n,]+/', $text, -1, PREG_SPLIT_NO_EMPTY);

        if ($parts === false) {
            return [];
        }

        $lines = [];
        foreach ($parts as $part) {
            $line = trim($part);
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * CP facet label overrides keyed by Algolia attribute name.
     *
     * @return array<string, string>
     */
    public function getInstantSearchFacetLabelsMap(): array
    {
        $raw = trim($this->instantSearchFacetLabels);
        if ($raw === '') {
            return [];
        }

        $map = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $parts = explode('|', $line, 2);
            if (count($parts) !== 2) {
                continue;
            }

            $label = trim($parts[0]);
            $attribute = trim($parts[1]);
            if ($label === '' || $attribute === '') {
                continue;
            }

            $map[$attribute] = $label;
        }

        return $map;
    }
}
