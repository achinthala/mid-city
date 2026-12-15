<?php

namespace modules\algoliasearch\services;

use Craft;
use craft\base\Component;
use modules\customapi\elements\Product;
use modules\algoliasearch\services\McQueryNormalizer;

/**
 * Algolia Search Service
 * 
 * Handles all Algolia search operations including:
 * - Searching Algolia indices
 * - Extracting product IDs from results
 * - Loading products from Craft using Algolia results
 * - Size attribute extraction from queries
 *
 * Search-results listing uses {@see getProductIdsAndFacets} with paged Algolia requests (1000 hits/page) up to
 * {@see ALGOLIA_RESULTS_MAX_TOTAL_HITS}. Autocomplete prefers {@see searchAutocompleteFromAlgolia} (no Craft load)
 * when hits include title and url; otherwise {@see searchWithFallback}/{@see searchAndLoadProducts}.
 */
class AlgoliaSearchService extends Component
{
    /**
     * Search-results page: page through Algolia until all matching hits are collected (for pagination and ID lists).
     * Algolia allows up to 1000 hits per request; we request that many per page until nbHits is satisfied.
     */
    private const ALGOLIA_RESULTS_PAGE_SIZE = 1000;

    /**
     * Hard cap so pathological queries cannot pull unbounded IDs (raise if catalog is larger).
     */
    private const ALGOLIA_RESULTS_MAX_TOTAL_HITS = 10000;

    /**
     * Only fetch attributes needed to map hits to Craft IDs (smaller JSON from Algolia).
     * Matches CSV-backed indices: productId + objectID (Craft entry id); no separate id/elementId/entryId fields.
     *
     * @var list<string>
     */
    private const ALGOLIA_HIT_ID_ATTRIBUTES = ['productId', 'objectID'];

    /**
     * Attributes for Algolia-only autocomplete (must include title + url for the fast path).
     * Keep in sync with fields actually present in the index (see CSV export / Algolia dashboard).
     *
     * @var list<string>
     */
    private const ALGOLIA_AUTOCOMPLETE_ATTRIBUTES = [
        'objectID',
        'productId',
        'title',
        'url',
        'category_id',
    ];

    /**
     * Cache raw Algolia ID lists briefly so filter + pagination endpoints sharing the same query reuse work.
     */
    private const PRODUCT_IDS_CACHE_SECONDS = 60;

    /**
     * @param array<string, mixed> $extra Merged into Algolia search params after hitsPerPage / attributesToRetrieve.
     * @return array<string, mixed>
     */
    private function baseAlgoliaSearchParams(int $hitsPerPage, array $extra = []): array
    {
        return array_merge([
            'hitsPerPage' => $hitsPerPage,
            'attributesToRetrieve' => self::ALGOLIA_HIT_ID_ATTRIBUTES,
        ], $extra);
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function autocompleteAlgoliaSearchParams(int $hitsPerPage, array $extra = []): array
    {
        return array_merge([
            'hitsPerPage' => $hitsPerPage,
            'attributesToRetrieve' => self::ALGOLIA_AUTOCOMPLETE_ATTRIBUTES,
        ], $extra);
    }

    /**
     * @param list<string> $indexNames
     */
    private function productIdsAndFacetsCacheKey(string $searchQuery, array $sizeValues, array $indexNames): string
    {
        $siteId = Craft::$app->getSites()->getCurrentSite()->id;

        return 'algoliaSearch:pif:' . hash('sha256', $searchQuery . "\0" . serialize($sizeValues) . "\0" . implode("\0", $indexNames) . "\0" . $siteId);
    }

    /**
     * @param list<mixed> $hits
     * @return list<int>
     */
    private function extractNumericIdsFromAlgoliaHits(array $hits): array
    {
        $ids = [];
        foreach ($hits as $hit) {
            $hit = is_array($hit) ? $hit : $this->normalizeAlgoliaSearchResponse($hit);
            $id = $hit['productId'] ?? $hit['objectID'] ?? null;
            if ($id !== null && $id !== '' && is_numeric($id)) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    /**
     * Paged Algolia search for the catalog results flow — collects ordered IDs for every matching hit
     * (up to {@see ALGOLIA_RESULTS_MAX_TOTAL_HITS}).
     *
     * @param list<string> $sizeValues
     * @return array{ids: list<int>, nbHits: int}
     */
    private function searchAlgoliaIndexAllPagesForProductIds(string $indexName, string $searchQuery, array $sizeValues): array
    {
        $algoliaFilters = [];
        foreach ($sizeValues as $size) {
            $algoliaFilters[] = "_search_size:\"$size\"";
        }
        $extra = [];
        if ($algoliaFilters !== []) {
            $extra['filters'] = implode(' OR ', $algoliaFilters);
        }

        $allIds = [];
        $page = 0;
        $nbHits = 0;

        while (true) {
            $searchParams = array_merge(
                $this->baseAlgoliaSearchParams(self::ALGOLIA_RESULTS_PAGE_SIZE, $extra),
                ['page' => $page]
            );

            $algoliaRaw = $this->searchIndex($indexName, $searchQuery, $searchParams);

            $algoliaResults = $this->normalizeAlgoliaSearchResponse($algoliaRaw);
            $hits = $algoliaResults['hits'] ?? [];

            if (!is_array($hits) || $hits === []) {
                break;
            }

            if ($page === 0) {
                $nbHits = (int) ($algoliaResults['nbHits'] ?? 0);
            }

            $allIds = array_merge($allIds, $this->extractNumericIdsFromAlgoliaHits($hits));

            if (count($allIds) >= self::ALGOLIA_RESULTS_MAX_TOTAL_HITS) {
                break;
            }

            $got = count($hits);
            if ($got < self::ALGOLIA_RESULTS_PAGE_SIZE) {
                break;
            }
            if ($nbHits > 0 && count($allIds) >= $nbHits) {
                break;
            }

            $page++;
            if ($page > 100) {
                break;
            }
        }

        return ['ids' => $allIds, 'nbHits' => $nbHits];
    }

    /**
     * Human-readable reason Algolia search cannot run, or null if {@see isAvailable()} is true.
     */
    public function getUnavailableReason(): ?string
    {
        if (AlgoliaCredentials::applicationId() === '') {
            return 'ALGOLIA_APPLICATION_ID is not set in the environment.';
        }
        if (AlgoliaCredentials::serverApiKey() === '') {
            return 'ALGOLIA_SERVER_API_KEY (or ALGOLIA_SEARCH_API_KEY) is not set in the environment.';
        }

        $module = Craft::$app->getModule('algolia-search');
        if ($module !== null) {
            $settings = $module->settings->getSettings();
            if (!$settings->enabled) {
                return 'Custom module "Algolia Search" has disabled Algolia in its CP settings.';
            }
        }

        return null;
    }

    /**
     * Check if Algolia is available and configured
     *
     * @return bool
     */
    public function isAvailable(): bool
    {
        return $this->getUnavailableReason() === null;
    }

    /**
     * Normalize TrendyMinds/Algolia search response to array for hits/nbHits access.
     *
     * @param mixed $raw
     * @return array<string, mixed>
     */
    private function normalizeAlgoliaSearchResponse(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if ($raw instanceof \Traversable) {
            return iterator_to_array($raw);
        }
        if (is_object($raw)) {
            return json_decode(json_encode($raw), true) ?: [];
        }

        return [];
    }

    /**
     * Check if fallback to Craft search is enabled
     * 
     * @return bool
     */
    public function isFallbackEnabled(): bool
    {
        $module = \Craft::$app->getModule('algolia-search');
        if ($module) {
            $settings = $module->settings->getSettings();
            return $settings->enableFallback;
        }

        return true; // Default to enabled
    }

    /**
     * Algolia index names from CP settings only: one per line (or comma-separated), in order.
     * Search methods try each index in this order until one returns hits (when applicable).
     *
     * @return list<string>
     */
    public function getPossibleIndexNames(): array
    {
        if (!$this->isAvailable()) {
            return [];
        }

        $module = \Craft::$app->getModule('algolia-search');
        $settings = $module->settings->getSettings();

        return $this->uniqueIndexNamesPreservingOrder($settings->getCustomIndexNamesArray());
    }

    /**
     * @param list<string> $names
     * @return list<string>
     */
    private function uniqueIndexNamesPreservingOrder(array $names): array
    {
        $seen = [];
        $out = [];
        foreach ($names as $name) {
            $name = trim((string) $name);
            if ($name === '' || isset($seen[$name])) {
                continue;
            }
            $seen[$name] = true;
            $out[] = $name;
        }

        return $out;
    }

    /**
     * First organic search hit for use as Algolia Recommend seed (same indices / size filters as ID search).
     *
     * @return array{indexName: string, objectID: string}|null
     */
    public function getFirstHitObjectIdForQuery(string $query): ?array
    {
        if (!$this->isAvailable()) {
            return null;
        }
        $trimmed = trim($query);
        if ($trimmed === '') {
            return null;
        }

        $sizeExtraction = $this->extractSizeAttributes($trimmed);
        $searchQuery = $sizeExtraction['query'];
        $sizeValues = $sizeExtraction['sizeValues'] ?? [];
        if (trim($searchQuery) === '') {
            return null;
        }

        $possibleIndexNames = $this->getPossibleIndexNames();
        if ($possibleIndexNames === []) {
            return null;
        }

        $extra = [];
        if ($sizeValues !== []) {
            $algoliaFilters = [];
            foreach ($sizeValues as $size) {
                $algoliaFilters[] = "_search_size:\"$size\"";
            }
            $extra['filters'] = implode(' OR ', $algoliaFilters);
        }

        foreach ($possibleIndexNames as $indexName) {
            try {
                $searchParams = array_merge(
                    $this->baseAlgoliaSearchParams(1, $extra),
                    ['page' => 0]
                );
                $algoliaRaw = $this->searchIndex($indexName, $searchQuery, $searchParams);
                $algoliaResults = $this->normalizeAlgoliaSearchResponse($algoliaRaw);
                $hits = $algoliaResults['hits'] ?? [];
                if (!is_array($hits) || $hits === []) {
                    continue;
                }
                $hit = $hits[0];
                $hit = is_array($hit) ? $hit : $this->normalizeAlgoliaSearchResponse($hit);
                $oid = $hit['objectID'] ?? $hit['objectId'] ?? null;
                if ($oid !== null && $oid !== '') {
                    return [
                        'indexName' => $indexName,
                        'objectID' => (string) $oid,
                    ];
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return null;
    }

    /**
     * Autocomplete-only: map Algolia hits to the same JSON shape as ProductsService autocomplete, without loading Craft.
     *
     * Skips hits missing non-empty title and url. Tries each configured index until a row list is returned.
     *
     * @return list<array{title: string, id: int|string, item_id: int, url: string, category_id: mixed}>
     */
    public function searchAutocompleteFromAlgolia(string $query, int $limit, array $sizeValues = []): array
    {
        if (!$this->isAvailable() || trim($query) === '' || $limit < 1) {
            return [];
        }

        $possibleIndexNames = $this->getPossibleIndexNames();
        if ($possibleIndexNames === []) {
            return [];
        }

        $extra = [];
        if ($sizeValues !== []) {
            $algoliaFilters = [];
            foreach ($sizeValues as $size) {
                $algoliaFilters[] = "_search_size:\"$size\"";
            }
            $extra['filters'] = implode(' OR ', $algoliaFilters);
        }

        foreach ($possibleIndexNames as $indexName) {
            try {
                $searchParams = array_merge(
                    $this->autocompleteAlgoliaSearchParams($limit, $extra),
                    ['page' => 0]
                );

                $algoliaRaw = $this->searchIndex($indexName, $query, $searchParams);
                $algoliaResults = $this->normalizeAlgoliaSearchResponse($algoliaRaw);
                $hits = $algoliaResults['hits'] ?? [];
                if (!is_array($hits) || $hits === []) {
                    continue;
                }

                $rows = [];
                foreach ($hits as $hit) {
                    $hit = is_array($hit) ? $hit : $this->normalizeAlgoliaSearchResponse($hit);
                    $row = $this->normalizeAutocompleteHitFromRecord($hit);
                    if ($row !== null) {
                        $rows[] = $row;
                    }
                    if (count($rows) >= $limit) {
                        return $rows;
                    }
                }

                if ($rows !== []) {
                    return $rows;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return [];
    }

    /**
     * @param array<string, mixed> $hit
     * @return array{title: string, id: int|string, item_id: int, url: string, category_id: mixed}|null
     */
    private function normalizeAutocompleteHitFromRecord(array $hit): ?array
    {
        $title = trim((string) ($hit['title'] ?? ''));
        if ($title === '') {
            return null;
        }

        $url = $this->resolveAutocompleteUrlFromHit($hit);
        if ($url === '') {
            return null;
        }

        $productId = $hit['productId'] ?? null;
        $objectId = $hit['objectID'] ?? $hit['objectId'] ?? null;

        $displayId = $productId;
        if ($displayId === null || $displayId === '') {
            $displayId = $objectId;
        }
        if ($displayId === null || $displayId === '') {
            return null;
        }

        $id = is_numeric($displayId) ? (int) $displayId : $displayId;

        // item_id: Craft element id when objectID is the entry id (CSV export); else productId.
        $itemId = 0;
        foreach (['objectID', 'objectId'] as $ek) {
            $v = $hit[$ek] ?? null;
            if ($v !== null && $v !== '' && is_numeric($v)) {
                $itemId = (int) $v;
                break;
            }
        }
        if ($itemId === 0 && $productId !== null && $productId !== '' && is_numeric($productId)) {
            $itemId = (int) $productId;
        }
        if ($itemId === 0 && is_numeric($displayId)) {
            $itemId = (int) $displayId;
        }
        if ($itemId === 0) {
            return null;
        }

        return [
            'title' => $title,
            'id' => $id,
            'item_id' => $itemId,
            'url' => $url,
            'category_id' => $this->resolveCategoryIdFromHit($hit),
        ];
    }

    /**
     * @param array<string, mixed> $hit
     */
    private function resolveAutocompleteUrlFromHit(array $hit): string
    {
        return trim((string) ($hit['url'] ?? ''));
    }

    /**
     * Normalize category for autocomplete: index may store a single id, an array, or a comma-separated list (CSV export).
     *
     * @param array<string, mixed> $hit
     */
    private function resolveCategoryIdFromHit(array $hit): mixed
    {
        $v = $hit['category_id'] ?? $hit['categoryId'] ?? null;
        if ($v === null || $v === '') {
            return null;
        }
        if (is_array($v)) {
            $ids = array_values(array_filter($v, static fn ($x) => $x !== null && $x !== ''));
            if ($ids === []) {
                return null;
            }
            // Prefer last entry to mirror ProductsService::mapSearchAutocompleteProducts (end of productType list).
            $picked = $ids[array_key_last($ids)];

            return is_numeric($picked) ? (int) $picked : null;
        }

        $s = trim((string) $v);
        if ($s === '') {
            return null;
        }
        if (str_contains($s, ',')) {
            $parts = preg_split('/\s*,\s*/', $s, -1, PREG_SPLIT_NO_EMPTY);
            if ($parts === false || $parts === []) {
                return null;
            }
            $last = $parts[array_key_last($parts)];

            return is_numeric($last) ? (int) $last : null;
        }

        return is_numeric($s) ? (int) $s : null;
    }

    /**
     * Extract size attributes from search query
     * 
     * Mimics ProductQuery::search logic for size extraction.
     * Returns array with cleaned query (sizes removed) and extracted size values.
     * 
     * @param string $query Original search query
     * @return array ['query' => string, 'sizeValues' => array]
     */
    public function extractSizeAttributes(string $query): array
    {
        $trimmed = trim($query);
        if ($trimmed === '') {
            return ['query' => $query, 'sizeValues' => []];
        }
        // Fast path: skip regex for queries without size patterns (no ", ', #, inch, ft)
        if (!preg_match('/["\'#]|inch|in\b|foot|ft|feet|\d\s*x\s*\d/i', $trimmed)) {
            return ['query' => $query, 'sizeValues' => []];
        }

        $original = $query;
        $sizeValues = [];

        // Standardize measurement units
        $value = preg_replace("/(?<=[\d+\s*])inch/", "\"", strtolower($query));
        $value = preg_replace("/(?<=[\d+\s*])in\b/", "\"", strtolower($value));
        $value = preg_replace("/(?<=[\d+\s*])(?:foot|ft|feet)/", "'", strtolower($value));

        // Find length measurements (e.g., 2", 2 1/2", 4', etc.)
        preg_match("/\b(?:(?<!\-)[\d]{1,2}\s)?[\d|\/|\-|\.]*\d+\s*[\"\']/", $value, $matches);

        if (count($matches)) {
            foreach ($matches as $str) {
                // Remove match from search string
                $value = str_replace($str, " ", $value);

                // Remove dash at beginning if present
                if (str_starts_with($str, "-")) {
                    $str = substr($str, 1);
                }

                // Replace .5, .25, or .75 with fraction
                $str = preg_replace("/^0?\.5/", "1/2", $str);
                $str = preg_replace("/^0?\.25/", "1/4", $str);
                $str = preg_replace("/^0?\.75/", "3/4", $str);
                $str = str_replace(".5", "-1/2", $str);
                $str = str_replace(".25", "-1/4", $str);
                $str = str_replace(".75", "-3/4", $str);

                // Remove lingering spaces before quotes
                $str = preg_replace("/\s*\"/", "\"", $str);
                $str = preg_replace("/\s*\'/", "'", $str);
                $str = trim($str);

                $extractedSizes = [$str];

                // Support for ft/in conversion
                if (str_contains($str, "'")) {
                    $extractedSizes[] = ((float)$str * 12) . '"';
                } elseif (str_contains($str, '"') && (float)$str / 12 == 0) {
                    $extractedSizes[] = ((float)$str / 12) . "'";
                }

                $sizeValues = array_merge($sizeValues, $extractedSizes);
            }

            // Remove lingering space at beginning
            $value = preg_replace("/^\s/", "", $value);
        } else {
            $value = $original;
        }

        // Extract #123 patterns (hash followed by numbers)
        $pattern = "/(?<=\s|^)#\d+\b/";
        preg_match_all($pattern, $value, $hashMatches);
        foreach ($hashMatches[0] as $match) {
            if (empty($match)) continue;
            $value = str_replace($match, "", $value);
            $sizeValues[] = $match;
        }

        // Clean up the query
        $value = trim($value);
        $value = preg_replace("/\s+/", " ", $value);

        return [
            'query' => $value,
            'sizeValues' => array_unique($sizeValues)
        ];
    }

    /**
     * Search Algolia and load Product elements from Craft
     *
     * @param string $indexName Algolia index name
     * @param string $query Search query
     * @param int $limit Result limit
     * @param array $select Ignored (kept for BC). Craft 5 requires default element columns; narrow selects break hydration.
     * @param array $sizeValues Optional array of size values to filter by
     * @return array<int, Product>
     */
    public function searchAndLoadProducts(string $indexName, string $query, int $limit, array $select, array $sizeValues = []): array
    {
        if (!$this->isAvailable()) {
            return [];
        }

        try {
            // Build search params - apply same size filters as getProductIdsAndFacets for consistency
            $extra = [];
            if (!empty($sizeValues)) {
                $algoliaFilters = [];
                foreach ($sizeValues as $size) {
                    $algoliaFilters[] = "_search_size:\"$size\"";
                }
                $extra['filters'] = implode(' OR ', $algoliaFilters);
            }
            $searchParams = $this->baseAlgoliaSearchParams($limit, $extra);

            $algoliaRaw = $this->searchIndex($indexName, $query, $searchParams);
            $algoliaResults = $this->normalizeAlgoliaSearchResponse($algoliaRaw);

            if (empty($algoliaResults['hits'])) {
                return [];
            }

            $elementIds = [];
            foreach ($algoliaResults['hits'] as $hit) {
                $hit = is_array($hit) ? $hit : $this->normalizeAlgoliaSearchResponse($hit);
                $id = $hit['productId'] ?? $hit['objectID'] ?? null;
                if ($id && is_numeric($id)) {
                    $elementIds[] = (int) $id;
                }
            }

            if (empty($elementIds)) {
                return [];
            }

            // Try productId first (CSV index uses PROD_ID), then id() (Craft index uses element id)
            // Do not use a narrow ->select() list: replacing Craft’s default " ** " select breaks Craft 5
            // hydration (elements_sites.content must load as one column, not per-field JSON fragments).
            $productQuery = Product::find()
                ->filterRestrictedAccess()
                ->with('productType')
                ->productId($elementIds);
            if (!empty($sizeValues)) {
                $productQuery->specification('_search_size', $sizeValues);
            }
            $products = $productQuery->limit($limit)->all();

            if (empty($products)) {
                $productQuery = Product::find()
                    ->filterRestrictedAccess()
                    ->with('productType')
                    ->id($elementIds);
                if (!empty($sizeValues)) {
                    $productQuery->specification('_search_size', $sizeValues);
                }
                $products = $productQuery->limit($limit)->all();
            }

            return $this->reorderProductsByAlgoliaIds($products, $elementIds);
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Reorder products to match Algolia ranking order (productId or element id).
     *
     * @param array $products Product elements from Craft
     * @param int[] $algoliaIds IDs from Algolia hits (in ranking order)
     * @return array Products in Algolia order
     */
    private function reorderProductsByAlgoliaIds(array $products, array $algoliaIds): array
    {
        if (empty($products) || empty($algoliaIds)) {
            return array_values($products);
        }
        $byProductId = [];
        $byId = [];
        foreach ($products as $p) {
            $id = (int)($p->id ?? 0);
            $productId = (int)($p->productId ?? 0);
            if ($id) $byId[$id] = $p;
            if ($productId) $byProductId[$productId] = $p;
        }
        $ordered = [];
        foreach ($algoliaIds as $aid) {
            $product = $byProductId[(int)$aid] ?? $byId[(int)$aid] ?? null;
            if ($product) {
                $ordered[] = $product;
            }
        }
        return $ordered;
    }

    /**
     * Resolve Algolia objectIDs to Craft element IDs.
     * objectID can be productId (CSV index) or element id (Craft index).
     *
     * @param int[] $rawIds IDs from Algolia hits
     * @return int[] Element IDs in same order as input (where found)
     */
    public function resolveAlgoliaIdsToElementIds(array $rawIds): array
    {
        if (empty($rawIds)) {
            return [];
        }

        // Try productId first (CSV index uses PROD_ID)
        // Don't apply filterRestrictedAccess here - ProductsService will filter when querying
        $products = Product::find()
            ->productId($rawIds)
            ->select(['id', 'productId'])
            ->asArray()
            ->all();
        $byProductId = [];
        foreach ($products as $p) {
            $byProductId[(int)$p['productId']] = (int)$p['id'];
        }

        $elementIds = [];
        foreach ($rawIds as $rawId) {
            if (isset($byProductId[$rawId])) {
                $elementIds[] = $byProductId[$rawId];
            }
        }

        if (!empty($elementIds)) {
            return $elementIds;
        }

        // Fallback: raw IDs are element ids (Craft index)
        $existing = array_flip(Product::find()->id($rawIds)->select('id')->asArray()->column());
        return array_values(array_filter($rawIds, fn($id) => isset($existing[$id])));
    }

    /**
     * Get ordered product IDs from Algolia search, resolved to Craft element IDs with filters.
     * Returns element IDs in Algolia ranking order (exact matches first).
     *
     * @param string $query Search query
     * @param array $craftFilters Optional: category, hideRestricted, sizeValues, partialQuery
     * @return array|null Array with 'ids' (element IDs in order) and 'sizeValues', or null
     */
    public function getOrderedProductIdsAndFacets(string $query, array $craftFilters = []): ?array
    {
        $result = $this->getProductIdsAndFacets($query);
        if (!$result || empty($result['ids'])) {
            return $result;
        }
        $filters = array_merge($craftFilters, ['sizeValues' => $result['sizeValues'] ?? []]);
        $orderedElementIds = $this->resolveAlgoliaIdsWithCraftFilters($result['ids'], $filters);

        return [
            'ids' => $orderedElementIds,
            'sizeValues' => $result['sizeValues'],
        ];
    }

    /**
     * Resolve Algolia IDs to Craft element IDs with filters applied, preserving Algolia order.
     */
    private function resolveAlgoliaIdsWithCraftFilters(array $algoliaIds, array $craftFilters): array
    {
        if (empty($algoliaIds)) {
            return [];
        }
        $query = Product::find()
            ->select(['id', 'productId'])
            ->filterRestrictedAccess()
            ->productId($algoliaIds);
        if (!empty($craftFilters['category'])) {
            $query->productType($craftFilters['category']);
        }
        if (!empty($craftFilters['hideRestricted'])) {
            $query->userPermissions();
        }
        if (!empty($craftFilters['sizeValues'])) {
            $query->specification("_search_size", $craftFilters['sizeValues']);
        }
        if (!empty($craftFilters['partialQuery'])) {
            $query->specificationsFromQuery(['or' => $craftFilters['partialQuery']]);
        }
        $products = $query->asArray()->all();
        if (empty($products)) {
            $query = Product::find()
                ->select(['id', 'productId'])
                ->filterRestrictedAccess()
                ->id($algoliaIds);
            if (!empty($craftFilters['category'])) {
                $query->productType($craftFilters['category']);
            }
            if (!empty($craftFilters['hideRestricted'])) {
                $query->userPermissions();
            }
            if (!empty($craftFilters['sizeValues'])) {
                $query->specification("_search_size", $craftFilters['sizeValues']);
            }
            if (!empty($craftFilters['partialQuery'])) {
                $query->specificationsFromQuery(['or' => $craftFilters['partialQuery']]);
            }
            $products = $query->asArray()->all();
        }
        $byProductId = [];
        $byId = [];
        foreach ($products as $p) {
            $id = (int)($p['id'] ?? 0);
            $productId = (int)($p['productId'] ?? 0);
            if ($id) $byId[$id] = $id;
            if ($productId) $byProductId[$productId] = $id;
        }
        $ordered = [];
        foreach ($algoliaIds as $aid) {
            $elementId = $byProductId[(int)$aid] ?? $byId[(int)$aid] ?? null;
            if ($elementId) {
                $ordered[] = $elementId;
            }
        }
        return $ordered;
    }

    /**
     * Get product IDs from Algolia search (paged until cap), plus size tokens extracted from the query.
     *
     * @param string $query Search query
     * @param array|null $sizeValues Optional array of size values to filter by
     * @return array|null Array with 'ids' and 'sizeValues', or null if Algolia not available
     */
    public function getProductIdsAndFacets(string $query, ?array $sizeValues = null): ?array
    {
        if (!$this->isAvailable()) {
            return null;
        }

        try {
            $possibleIndexNames = $this->getPossibleIndexNames();

            // Extract size attributes from query if not provided
            if ($sizeValues === null) {
                $sizeExtraction = $this->extractSizeAttributes($query);
                $searchQuery = $sizeExtraction['query'];
                $sizeValues = $sizeExtraction['sizeValues'];
            } else {
                $searchQuery = $query;
            }

            if (trim($searchQuery) === '') {
                return null;
            }

            if ($possibleIndexNames === []) {
                return ['ids' => [], 'sizeValues' => $sizeValues ?? []];
            }

            $cache = Craft::$app->getCache();
            $cacheKey = $this->productIdsAndFacetsCacheKey(
                $searchQuery,
                array_values($sizeValues ?? []),
                $possibleIndexNames
            );
            $cached = $cache->get($cacheKey);
            if ($cached !== false && is_array($cached)) {
                return $cached;
            }

            foreach ($possibleIndexNames as $indexName) {
                try {
                    $paged = $this->searchAlgoliaIndexAllPagesForProductIds(
                        $indexName,
                        $searchQuery,
                        array_values($sizeValues ?? [])
                    );
                    $ids = $paged['ids'];
                    $nbHits = $paged['nbHits'];

                    if ($ids === [] && $nbHits === 0) {
                        continue;
                    }

                    if ($ids === []) {
                        continue;
                    }

                    $out = [
                        'ids' => $ids,
                        'sizeValues' => $sizeValues,
                    ];
                    $cache->set($cacheKey, $out, self::PRODUCT_IDS_CACHE_SECONDS);

                    return $out;
                } catch (\Throwable $e) {
                    continue;
                }
            }

            return ['ids' => [], 'sizeValues' => $sizeValues ?? []];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Get product IDs from Algolia search (without loading full products)
     *
     * @param string $query Search query
     * @return array|null Array of product IDs, or null if Algolia not available
     */
    public function getProductIds(string $query): ?array
    {
        $result = $this->getProductIdsAndFacets($query);
        return $result ? $result['ids'] : null;
    }

    /**
     * Try searching multiple index names until one succeeds
     *
     * @param string $query Search query
     * @param int $limit Result limit
     * @param array $select Unused; kept for backward compatibility (narrow selects break Craft 5 element hydration).
     * @param array $sizeValues Optional size values
     * @return array<int, Product>
     */
    public function searchWithFallback(string $query, int $limit, array $select, array $sizeValues = []): array
    {
        if (!$this->isAvailable()) {
            return [];
        }

        // Use product indices only - never fall back to pages index
        $possibleIndexNames = $this->getPossibleIndexNames();

        if (empty($possibleIndexNames)) {
            return [];
        }

        foreach ($possibleIndexNames as $indexName) {
            try {
                $products = $this->searchAndLoadProducts($indexName, $query, $limit, $select, $sizeValues);
                if (!empty($products)) {
                    return $products;
                }
            } catch (\Exception $e) {
                continue; // Try next index name
            }
        }

        return [];
    }

    /**
     * Safe config for InstantSearch.js in the browser. Requires `ALGOLIA_APPLICATION_ID` and
     * `ALGOLIA_SEARCH_API_KEY` in the environment (search-only key — never an Admin key in the browser).
     *
     * Hits per page are set by InstantSearch `configure` / `hitsPerPage` widgets (default 12).
     * Browser config always includes `filters: status:enabled`.
     *
     * @return array<string, mixed>|null
     */
    public function getInstantSearchClientConfig(string $initialQuery = ''): ?array
    {
        $cfg = $this->buildBrowserAlgoliaConfig($initialQuery);
        if ($cfg === null) {
            return null;
        }

        $module = Craft::$app->getModule('algolia-search');
        $raw = '';
        $categoryPreferredLayout = false;
        if ($module !== null) {
            $settings = $module->settings->getSettings();
            $raw = (string) ($settings->instantSearchSortBy ?? '');
            $categoryPreferredLayout = (bool) ($settings->instantSearchCategoryPreferredLayout ?? false);
        }

        $primary = (string) ($cfg['indexName'] ?? '');
        $items = $this->normalizeInstantSearchSortByItems($primary, $raw);
        $cfg['sortByItems'] = $items;
        if ($items !== []) {
            $cfg['indexName'] = trim((string) $items[0]['value']);
        }

        $faceting = $this->getIndexFacetingConfig((string) ($cfg['indexName'] ?? ''));
        $cfg['searchableFacetAttributes'] = $faceting['searchable'];
        $cfg['facetAttributes'] = $faceting['facets'];
        $cfg['instantSearchCategoryPreferredLayout'] = $categoryPreferredLayout;

        // All Product Certification Tag IDs — InstantSearch builds hideRestricted filters
        // as NOT permission_tag_ids:<id> for tags the viewer does not have (parity with Craft userPermissions()).
        $cfg['allPermissionTagIds'] = $this->getAllPermissionTagIds();

        return $cfg;
    }

    /**
     * @return list<int>
     */
    private function getAllPermissionTagIds(): array
    {
        if (!class_exists(\modules\midcitycommerce\elements\ProductPermissionTag::class)) {
            return [];
        }

        try {
            $rawIds = \modules\midcitycommerce\elements\ProductPermissionTag::find()->ids();
        } catch (\Throwable $e) {
            Craft::warning(
                'Could not load ProductPermissionTag IDs for InstantSearch: ' . $e->getMessage(),
                __METHOD__
            );

            return [];
        }

        if ($rawIds instanceof \Illuminate\Support\Collection) {
            $rawIds = $rawIds->all();
        } elseif (!is_array($rawIds)) {
            $rawIds = $rawIds ? (array) $rawIds : [];
        }

        return array_values(array_map('intval', $rawIds));
    }

    /**
     * Attribute names declared `searchable(...)` in the Algolia index attributesForFaceting.
     *
     * @return list<string>
     */
    public function getSearchableFacetAttributes(string $indexName): array
    {
        return $this->getIndexFacetingConfig($indexName)['searchable'];
    }

    /**
     * Facets for InstantSearch sidebar — derived from Algolia index settings only.
     *
     * @return list<array{attribute: string, label: string}>
     */
    public function getInstantSearchFacetAttributes(string $indexName): array
    {
        return $this->getIndexFacetingConfig($indexName)['facets'];
    }

    /**
     * @return array{searchable: list<string>, facets: list<array{attribute: string, label: string}>}
     */
    private function getIndexFacetingConfig(string $indexName): array
    {
        $indexName = trim($indexName);
        if ($indexName === '') {
            return ['searchable' => [], 'facets' => []];
        }

        $cacheKey = 'algolia-index-faceting-' . md5($indexName);
        $cache = Craft::$app->getCache();
        $cached = $cache->get($cacheKey);
        if (is_array($cached) && isset($cached['searchable'], $cached['facets'])) {
            $cached['facets'] = $this->applyInstantSearchFacetLabelOverrides($cached['facets']);

            return $cached;
        }

        $config = $this->fetchIndexFacetingFromAlgolia($indexName);
        $cache->set($cacheKey, $config, 3600);
        $config['facets'] = $this->applyInstantSearchFacetLabelOverrides($config['facets']);

        return $config;
    }

    /**
     * @param list<array{attribute: string, label: string}> $facets
     * @return list<array{attribute: string, label: string}>
     */
    private function applyInstantSearchFacetLabelOverrides(array $facets): array
    {
        $module = Craft::$app->getModule('algolia-search');
        if ($module === null) {
            return $facets;
        }

        $overrides = $module->settings->getSettings()->getInstantSearchFacetLabelsMap();
        if ($overrides === []) {
            return $facets;
        }

        $out = [];
        foreach ($facets as $facet) {
            $attribute = (string) ($facet['attribute'] ?? '');
            if ($attribute !== '' && isset($overrides[$attribute])) {
                $facet['label'] = $overrides[$attribute];
            }
            $out[] = $facet;
        }

        return $out;
    }

    /**
     * @return array{searchable: list<string>, facets: list<array{attribute: string, label: string}>}
     */
    private function fetchIndexFacetingFromAlgolia(string $indexName): array
    {
        $client = AlgoliaCredentials::createSearchClient();
        if ($client === null) {
            return ['searchable' => [], 'facets' => []];
        }

        try {
            $settings = $this->normalizeAlgoliaSearchResponse($client->getSettings($indexName));
        } catch (\Throwable) {
            return ['searchable' => [], 'facets' => []];
        }

        $faceting = $settings['attributesForFaceting'] ?? [];
        if (!is_array($faceting)) {
            return ['searchable' => [], 'facets' => []];
        }

        $searchable = [];
        $facetAttributes = [];
        $seen = [];

        foreach ($faceting as $entry) {
            if (!is_string($entry)) {
                continue;
            }

            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }

            if (preg_match('/^filterOnly\(([^)]+)\)$/', $entry, $filterOnlyMatch)) {
                continue;
            }

            $attribute = '';
            if (preg_match('/^searchable\(([^)]+)\)$/', $entry, $searchableMatch)) {
                $attribute = trim($searchableMatch[1]);
                if ($attribute !== '') {
                    $searchable[] = $attribute;
                }
            } elseif (preg_match('/^[a-zA-Z_][a-zA-Z0-9_.]*$/', $entry)) {
                $attribute = $entry;
            }

            if ($attribute === '' || isset($seen[$attribute])) {
                continue;
            }

            $seen[$attribute] = true;
            $facetAttributes[] = [
                'attribute' => $attribute,
                'label' => $this->humanizeFacetAttributeLabel($attribute),
            ];
        }

        $order = $settings['renderingContent']['facetOrdering']['facets']['order'] ?? null;
        if (is_array($order) && $order !== []) {
            $facetAttributes = $this->orderFacetAttributes($facetAttributes, $order);
        }

        return [
            'searchable' => array_values(array_unique($searchable)),
            'facets' => $facetAttributes,
        ];
    }

    /**
     * @param list<array{attribute: string, label: string}> $facets
     * @param list<string> $order
     * @return list<array{attribute: string, label: string}>
     */
    private function orderFacetAttributes(array $facets, array $order): array
    {
        $byAttribute = [];
        foreach ($facets as $facet) {
            $byAttribute[$facet['attribute']] = $facet;
        }

        $ordered = [];
        foreach ($order as $attribute) {
            if (!is_string($attribute)) {
                continue;
            }
            $attribute = trim($attribute);
            if ($attribute === '' || !isset($byAttribute[$attribute])) {
                continue;
            }
            $ordered[] = $byAttribute[$attribute];
            unset($byAttribute[$attribute]);
        }

        foreach ($byAttribute as $facet) {
            $ordered[] = $facet;
        }

        return $ordered;
    }

    private function humanizeFacetAttributeLabel(string $attribute): string
    {
        $label = str_replace('_', ' ', $attribute);
        $label = (string) preg_replace('/([a-z])([A-Z])/', '$1 $2', $label);

        return ucwords(strtolower($label));
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private function normalizeInstantSearchSortByItems(string $primaryIndex, string $raw): array
    {
        $primaryIndex = trim($primaryIndex);
        if ($primaryIndex === '') {
            return [];
        }

        $raw = trim($raw);
        $rows = [];
        if ($raw !== '') {
            foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#')) {
                    continue;
                }
                $parts = explode('|', $line, 2);
                $label = trim($parts[0] ?? '');
                $idx = isset($parts[1]) ? trim($parts[1]) : '';
                if ($label === '') {
                    continue;
                }
                if ($idx === '') {
                    $idx = $primaryIndex;
                }
                $rows[] = ['label' => $label, 'value' => $idx];
            }
        }

        if ($rows === []) {
            $rows[] = ['label' => 'Most relevant', 'value' => $primaryIndex];
        }

        $seen = [];
        $out = [];
        foreach ($rows as $row) {
            $v = $row['value'];
            if ($v === '' || isset($seen[$v])) {
                continue;
            }
            $seen[$v] = true;
            $out[] = $row;
        }

        return $out !== [] ? $out : [['label' => 'Most relevant', 'value' => $primaryIndex]];
    }

    /**
     * Map CP "Product Search Filters" spec name (table column `name`) to Algolia record attributes
     * produced by {@see ProductFeedExportService::csvHeader()} / CSV import — e.g. `Brand` → `brand`,
     * `Search Size` / `Search_Size` → `searchSize`, `Categories` → `category_label`.
     */
    public function normalizeInstantSearchFacetAttribute(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return '';
        }

        $fold = strtolower(str_replace([' ', '_', '-'], '', $name));
        static $map = [
            'brand' => 'brand',
            'manufacturer' => 'manufacturer',
            'searchsize' => 'searchSize',
            'size' => 'searchSize',
            'modelnumber' => 'modelNumber',
            'categoryid' => 'category_id',
            'categories' => 'category_label',
            'category' => 'category_label',
            'producttype' => 'category_label',
            'categorylabel' => 'category_label',
            'productid' => 'productId',
            'keywords' => 'keywords',
            'status' => 'status',
            'upc' => 'upc',
            'description' => 'description',
        ];
        if (isset($map[$fold])) {
            return $map[$fold];
        }

        if (preg_match('/^[a-z][a-zA-Z0-9]*$/', $name)) {
            return $name;
        }

        $parts = preg_split('/[\s_\-]+/', $name, -1, PREG_SPLIT_NO_EMPTY);
        if ($parts === false || $parts === []) {
            return $name;
        }

        $first = array_shift($parts);
        $rest = array_map(
            static fn(string $w): string => $w === '' ? '' : ucfirst(strtolower($w)),
            $parts
        );

        return strtolower($first) . implode('', $rest);
    }

    /**
     * Algolia client config for the header SearchBar autocomplete (Vue). Uses {@see Settings::suggestedProductsLimit} as hitsPerPage.
     *
     * @return array{applicationId: string, apiKey: string, indexName: string, initialQuery: string, filters: string, hitsPerPage: int}|null
     */
    public function getSearchBarAlgoliaConfig(): ?array
    {
        $cfg = $this->buildBrowserAlgoliaConfig('');
        if ($cfg === null) {
            return null;
        }

        $limit = 10;
        $module = Craft::$app->getModule('algolia-search');
        if ($module !== null) {
            $limit = (int) $module->settings->getSettings()->suggestedProductsLimit;
            if ($limit < 1) {
                $limit = 10;
            }
            if ($limit > 50) {
                $limit = 50;
            }
        }

        $cfg['hitsPerPage'] = $limit;

        return $cfg;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildBrowserAlgoliaConfig(string $initialQuery): ?array
    {
        if (!$this->isAvailable()) {
            return null;
        }

        $applicationId = AlgoliaCredentials::applicationId();
        $searchOnlyKey = AlgoliaCredentials::searchApiKey();
        if ($applicationId === '' || $searchOnlyKey === '') {
            return null;
        }

        $allIndices = $this->getPossibleIndexNames();
        $productIndices = array_values(array_filter(
            $allIndices,
            static fn(string $n): bool => stripos($n, 'products') !== false
        ));
        $tryOrder = $productIndices !== [] ? $productIndices : $allIndices;
        $indexName = $tryOrder[0] ?? '';
        if ($indexName === '') {
            return null;
        }

        return [
            'applicationId' => $applicationId,
            'apiKey' => $searchOnlyKey,
            'indexName' => $indexName,
            'initialQuery' => $initialQuery,
            // Always exclude disabled CSV rows (status is written by ProductFeedExportService).
            'filters' => 'status:enabled',
        ];
    }

    /**
     * @param array<string, mixed> $searchParams
     */
    private function searchIndex(string $indexName, string $query, array $searchParams): mixed
    {
        $client = AlgoliaCredentials::createSearchClient();
        if ($client === null) {
            throw new \RuntimeException('Algolia SearchClient is not configured.');
        }

        $query = McQueryNormalizer::normalizeForAlgolia($query);

        return $client->searchSingleIndex($indexName, array_merge(['query' => $query], $searchParams));
    }
}
