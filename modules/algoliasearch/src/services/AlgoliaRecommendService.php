<?php

namespace modules\algoliasearch\services;

use Algolia\AlgoliaSearch\Exceptions\NotFoundException;
use Algolia\AlgoliaSearch\Api\RecommendClient;
use Algolia\AlgoliaSearch\Api\SearchClient;
use Craft;
use craft\base\Component;
use modules\customapi\elements\Product;

/**
 * Algolia Recommend API — request parameters depend on the trained model (
 * {@see https://www.algolia.com/doc/rest-api/recommend/}).
 *
 * **looking-similar** — Recommends items that look similar to the record whose primary key is `objectID`,
 * using **image-related attributes** present on index records (configure the image field(s) when training
 * the model in the Algolia dashboard). Same REST call as other models: {@link RecommendClient::getRecommendations()}
 * with `model` => `looking-similar`, `indexName`, and `objectID`. Historical JS helper:
 * {@see https://www.algolia.com/doc/libraries/sdk/v1/methods/get-looking-similar}
 * Unified client: {@see https://www.algolia.com/doc/libraries/sdk/methods/recommend/get-recommendations}
 *
 * **related-products** / **bought-together** — See Algolia model docs for required parameters (e.g. events for FBT).
 *
 * @see https://www.algolia.com/doc/rest-api/recommend/
 */
class AlgoliaRecommendService extends Component
{
    /**
     * Ask Recommend to return the same storefront fields the mapper expects.
     * Some models (especially looking-similar) can otherwise return ultra-minimal hits and map to zero rows.
     *
     * @var list<string>
     */
    private const RECOMMEND_ATTRIBUTES_TO_RETRIEVE = [
        'objectID',
        'objectId',
        'productId',
        'title',
        'name',
        'productTitle',
        'product_title',
        'url',
        'permalink',
        'link',
        'productUrl',
        'product_url',
        'PRODUCT_URL',
        'category_id',
        'categoryId',
        'image',
        'image_link',
        'imageLink',
        'image_url',
        'SM_MAIN_IMAGE',
        'PRODUCT_IMAGE_1',
    ];

    /** Algolia index facet used for brand in Recommend preview / InstantSearch (PlainText `manufacturer` on products). */
    private const LOOKING_SIMILAR_MANUFACTURER_ATTRIBUTE = 'manufacturer';

    /**
     * Whether Recommend is turned on in module settings and base Algolia is available.
     */
    public function isEnabled(): bool
    {
        $module = Craft::$app->getModule('algolia-search');
        if ($module === null) {
            return false;
        }

        if (!$module->settings->getSettings()->recommendEnabled) {
            return false;
        }

        return $module->search->isAvailable();
    }

    /**
     * @return array{
     *     blocks: list<array{model: string, title: string, recommendations: list<array<string, mixed>}>
     *     recommendations: list<array<string, mixed>>,
     *     modelUsed: ?string,
     *     modelTitle: ?string,
     *     enabledModels: list<string>,
     * }
     */
    public function getProductRecommendations(?string $query, ?string $seedObjectId): array
    {
        $emptyBaseStatic = [
            'blocks' => [],
            'recommendations' => [],
            'modelUsed' => null,
            'modelTitle' => null,
        ];

        if (!$this->isEnabled()) {
            return $emptyBaseStatic + ['enabledModels' => []];
        }

        $module = Craft::$app->getModule('algolia-search');
        /** @var AlgoliaSearchService $search */
        $search = $module->search;
        $settings = $module->settings->getSettings();

        $max = max(1, min(30, $settings->recommendMaxResults));
        $modelsToTry = $settings->getEnabledRecommendModelsInTryOrder();
        $emptyBase = $emptyBaseStatic + ['enabledModels' => $modelsToTry];
        if ($modelsToTry === []) {
            return $emptyBase;
        }

        $explicitSeed = trim((string) $seedObjectId);
        /** @var list<string> */
        $seedCandidates = [];

        /** @var list<string> */
        $indexNames = [];
        if ($explicitSeed !== '') {
            $indexNames = $search->getPossibleIndexNames();
            $seedCandidates = $this->expandRecommendSeedCandidates($explicitSeed);
        } else {
            $q = $query !== null ? trim($query) : '';
            if ($q === '') {
                return $emptyBase;
            }
            $first = $search->getFirstHitObjectIdForQuery($q);
            if ($first === null) {
                return $emptyBase;
            }
            $indexNames = [$first['indexName']];
            $seedCandidates = [$first['objectID']];
        }

        if ($indexNames === [] || $seedCandidates === []) {
            return $emptyBase;
        }

        $client = $this->createRecommendClient();
        if ($client === null) {
            return $emptyBase;
        }

        // Same-brand Looking similar: apply seed product Manufacturer when known (filters belong in Algolia otherwise).
        $manufacturerSource = $explicitSeed !== '' ? $explicitSeed : (string) ($seedCandidates[0] ?? '');
        $seedManufacturer = $this->resolveManufacturerForRecommendSeed($manufacturerSource !== '' ? $manufacturerSource : null);

        $lsManufacturerFilters = '';
        if ($seedManufacturer !== null && $seedManufacturer !== '') {
            $lsManufacturerFilters = self::algoliaFacetEqualityClause(
                self::LOOKING_SIMILAR_MANUFACTURER_ATTRIBUTE,
                $seedManufacturer
            );
        }

        $blocks = [];
        foreach ($modelsToTry as $tryModel) {
            $mapped = $this->fetchRecommendationsForModel(
                $client,
                $indexNames,
                $seedCandidates,
                $tryModel,
                $max,
                $lsManufacturerFilters,
                $lsManufacturerFilters
            );
            if ($mapped === []) {
                continue;
            }
            $blocks[] = [
                'model' => $tryModel,
                'title' => $settings->getRecommendBlockTitle($tryModel),
                'recommendations' => $mapped,
            ];
        }

        $first = $blocks[0] ?? null;

        return [
            'blocks' => $blocks,
            'recommendations' => $first['recommendations'] ?? [],
            'modelUsed' => $first['model'] ?? null,
            'modelTitle' => $first !== null ? $settings->getRecommendBlockTitle((string) $first['model']) : null,
            'enabledModels' => $modelsToTry,
        ];
    }

    /**
     * @param list<string> $indexNames
     * @param list<string> $seedCandidates
     * @return list<array{title: string, id: int|string, item_id: int, url: string, category_id: mixed, image?: string}>
     */
    private function fetchRecommendationsForModel(
        RecommendClient $client,
        array $indexNames,
        array $seedCandidates,
        string $tryModel,
        int $max,
        string $lookingSimilarQueryFilters = '',
        string $lookingSimilarFallbackFilters = '',
    ): array {
        foreach ($indexNames as $indexName) {
            $indexName = trim((string) $indexName);
            if ($indexName === '') {
                continue;
            }
            foreach ($seedCandidates as $seed) {
                $seed = trim((string) $seed);
                if ($seed === '') {
                    continue;
                }

                $canonical = $this->canonicalRecommendSeedForIndex($indexName, $seed);

                // Looking similar is keyed by the index’s `objectID`. That may be the Craft id **or** the MC# (productId);
                // Recommend preview often uses MC# while PDP passes element id first. Try both when they differ.
                if ($tryModel === 'looking-similar') {
                    $trySeeds = [];
                    if ($canonical !== null) {
                        $trySeeds[] = $canonical;
                    }
                    if ($canonical === null || $seed !== $canonical) {
                        $trySeeds[] = $seed;
                    }
                    /** @var list<string> */
                    $trySeeds = array_values(array_unique(array_filter($trySeeds, static fn (string $s): bool => $s !== '')));
                    if ($trySeeds === []) {
                        continue;
                    }
                } else {
                    $trySeeds = [];
                    if ($canonical !== null && $canonical !== $seed) {
                        $trySeeds[] = $canonical;
                    }
                    $trySeeds[] = $seed;
                    /** @var list<string> */
                    $trySeeds = array_values(array_unique(array_filter($trySeeds, static fn (string $s): bool => $s !== '')));
                }

                foreach ($trySeeds as $trySeed) {
                    foreach (self::recommendRequestVariants(
                        $tryModel,
                        $indexName,
                        $trySeed,
                        $max,
                        $lookingSimilarQueryFilters,
                        $lookingSimilarFallbackFilters
                    ) as $request) {
                        try {
                            $raw = $client->getRecommendations([$request]);
                            $response = self::normalizeRecommendResponse($raw);
                            $results = $response['results'] ?? [];
                            if ($results === [] || !isset($results[0]) || !is_array($results[0])) {
                                continue;
                            }
                            $firstBlock = $results[0];
                            if (isset($firstBlock['message']) && is_string($firstBlock['message']) && $firstBlock['message'] !== '') {
                                continue;
                            }
                            $hits = $firstBlock['hits'] ?? [];
                            if (!is_array($hits) || $hits === []) {
                                continue;
                            }

                            $mapped = $this->mapHitsToProductRows($hits, $max);
                            if ($mapped !== []) {
                                return $mapped;
                            }
                        } catch (\Throwable) {
                            continue;
                        }
                    }
                }
            }
        }

        // Invalid Looking similar filter strings break every variant; retry once without filters.
        if ($tryModel === 'looking-similar' && ($lookingSimilarQueryFilters !== '' || $lookingSimilarFallbackFilters !== '')) {
            return $this->fetchRecommendationsForModel(
                $client,
                $indexNames,
                $seedCandidates,
                $tryModel,
                $max,
                '',
                ''
            );
        }

        return [];
    }

    /**
     * @param mixed $raw
     * @return array<string, mixed>
     */
    private static function normalizeRecommendResponse(mixed $raw): array
    {
        if ($raw === null) {
            return [];
        }
        if (is_array($raw)) {
            return $raw;
        }
        if (is_object($raw)) {
            $enc = json_encode($raw);
            if ($enc !== false) {
                $dec = json_decode($enc, true);

                return is_array($dec) ? $dec : [];
            }
        }

        return [];
    }

    /**
     * Resolve the index record’s true `objectID` via Algolia (Looking Similar embeddings are keyed by that value;
     * passing a Craft id when the index uses MC# as objectID often yields zero hits).
     */
    private function canonicalRecommendSeedForIndex(string $indexName, string $seed): ?string
    {
        $seed = trim($seed);
        if ($seed === '') {
            return null;
        }

        $search = $this->createSearchClient();
        if ($search !== null) {
            try {
                /** @var list<string> */
                $objectAttempts = [$seed];
                if (is_numeric($seed)) {
                    $objectAttempts[] = (string) (int) $seed;
                }
                $objectAttempts = array_values(array_unique(array_filter($objectAttempts, static fn (string $s): bool => $s !== '')));
                foreach ($objectAttempts as $oid) {
                    try {
                        $obj = self::normalizeRecommendResponse($search->getObject($indexName, $oid));
                        if ($obj === []) {
                            continue;
                        }
                        $resolved = $obj['objectID'] ?? $obj['objectId'] ?? $oid;
                        if ($resolved !== null && $resolved !== '') {
                            return (string) $resolved;
                        }
                    } catch (NotFoundException $e) {
                        continue;
                    } catch (\Throwable $e) {
                        continue;
                    }
                }
            } catch (\Throwable $e) {
                // fall through to filtered search
            }
        }

        /** @var list<string> */
        $filterAttempts = [];
        $combined = $this->algoliaFilterForSeedLookup($seed);
        if ($combined !== null) {
            $filterAttempts[] = $combined;
        }
        if (is_numeric($seed)) {
            $n = (int) $seed;
            $filterAttempts[] = "objectID:{$n}";
            $filterAttempts[] = "productId:{$n}";
            // CSV-backed indices sometimes expose MC# under PROD_ID (see AlgoliaSearchService).
            $filterAttempts[] = "PROD_ID:{$n}";
        }
        $filterAttempts = array_values(array_unique(array_filter($filterAttempts, static fn (string $f): bool => $f !== '')));

        foreach ($filterAttempts as $filters) {
            try {
                $client = AlgoliaCredentials::createSearchClient();
                if ($client === null) {
                    continue;
                }
                $raw = $client->searchSingleIndex($indexName, [
                    'query' => '',
                    'hitsPerPage' => 1,
                    'filters' => $filters,
                    'attributesToRetrieve' => ['objectID', 'objectId'],
                ]);
            } catch (\Throwable $e) {
                continue;
            }

            $raw = self::normalizeRecommendResponse($raw);
            $hits = $raw['hits'] ?? [];
            if (!is_array($hits) || $hits === [] || !is_array($hits[0])) {
                continue;
            }

            $oid = $hits[0]['objectID'] ?? $hits[0]['objectId'] ?? null;
            if ($oid === null || $oid === '') {
                continue;
            }

            return (string) $oid;
        }

        return null;
    }

    /**
     * Prefer filterable `objectID` / `productId` (synonymous with how records are found elsewhere in this codebase).
     */
    private function algoliaFilterForSeedLookup(string $seed): ?string
    {
        $seed = trim($seed);
        if ($seed === '') {
            return null;
        }

        if (is_numeric($seed)) {
            $n = (int) $seed;

            return "(objectID:{$n} OR productId:{$n} OR PROD_ID:{$n})";
        }

        $escaped = str_replace('\\', '\\\\', $seed);
        $escaped = str_replace('"', '\\"', $escaped);

        return 'objectID:"' . $escaped . '"';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function recommendRequestVariants(
        string $model,
        string $indexName,
        string $seed,
        int $max,
        string $lookingSimilarQueryFilters,
        string $lookingSimilarFallbackFilters
    ): array {
        if ($model === 'looking-similar') {
            return [
                self::lookingSimilarRecommendRequest($indexName, $seed, $max, false, $lookingSimilarQueryFilters, $lookingSimilarFallbackFilters),
                self::lookingSimilarRecommendRequest($indexName, $seed, $max, true, $lookingSimilarQueryFilters, $lookingSimilarFallbackFilters),
            ];
        }

        $base = [
            'indexName' => $indexName,
            'objectID' => $seed,
            'model' => $model,
        ];
        if ($max > 0) {
            $base['maxRecommendations'] = $max;
        }

        return [
            array_merge($base, [
                'queryParameters' => [
                    'attributesToRetrieve' => self::RECOMMEND_ATTRIBUTES_TO_RETRIEVE,
                ],
            ]),
        ];
    }

    /**
     * One Looking similar Recommend sub-request (mirrors instantsearch.js `lookingSimilar` widget options).
     *
     * @param bool $withAttributesToRetrieve When false, only optional filters / fallback are added (avoids some API edge cases).
     */
    private static function lookingSimilarRecommendRequest(
        string $indexName,
        string $seed,
        int $max,
        bool $withAttributesToRetrieve,
        string $filters,
        string $fallbackFilters
    ): array {
        $req = [
            'indexName' => $indexName,
            'objectID' => $seed,
            'model' => 'looking-similar',
        ];
        if ($max > 0) {
            $req['maxRecommendations'] = $max;
        }

        $queryParameters = [];
        if ($withAttributesToRetrieve) {
            $queryParameters['attributesToRetrieve'] = self::RECOMMEND_ATTRIBUTES_TO_RETRIEVE;
        }
        if ($filters !== '') {
            $queryParameters['filters'] = $filters;
        }
        if ($queryParameters !== []) {
            $req['queryParameters'] = $queryParameters;
        }
        if ($fallbackFilters !== '') {
            $req['fallbackParameters'] = ['filters' => $fallbackFilters];
        }

        return $req;
    }

    /**
     * Single facet equality clause for Algolia `filters` string, e.g. `("manufacturer":"Milwaukee Tool")`.
     */
    private static function algoliaFacetEqualityClause(string $attribute, string $value): string
    {
        $value = trim($value);
        if ($value === '' || trim($attribute) === '') {
            return '';
        }
        $escaped = str_replace('\\', '\\\\', $value);
        $escaped = str_replace('"', '\\"', $escaped);

        return '("' . $attribute . '":"' . $escaped . '")';
    }

    /**
     * PlainText manufacturer for the product matching the Recommend seed (Craft id or MC#).
     */
    private function resolveManufacturerForRecommendSeed(?string $seed): ?string
    {
        $seed = trim((string) $seed);
        if ($seed === '' || !is_numeric($seed)) {
            return null;
        }
        $n = (int) $seed;

        $byElementId = Product::find()->id($n)->one();
        if ($byElementId !== null) {
            $m = trim((string) ($byElementId->manufacturer ?? ''));

            return $m !== '' ? $m : null;
        }

        $byMc = Product::find()->productId($n)->one();
        if ($byMc !== null) {
            $m = trim((string) ($byMc->manufacturer ?? ''));

            return $m !== '' ? $m : null;
        }

        return null;
    }

    /**
     * Algolia records may use Craft entry id or Mid-City productId (MC#) as objectID. PDP often passes entry id only.
     *
     * @return list<string>
     */
    private function expandRecommendSeedCandidates(string $seed): array
    {
        $seed = trim($seed);
        if ($seed === '') {
            return [];
        }
        $candidates = [$seed];
        if (!is_numeric($seed)) {
            return $candidates;
        }
        $n = (int) $seed;

        $byElementId = Product::find()->id($n)->one();
        if ($byElementId !== null) {
            $mc = $byElementId->productId ?? null;
            if ($mc !== null && $mc !== '' && (string) $mc !== (string) $seed) {
                $candidates[] = (string) $mc;
            }

            return array_values(array_unique($candidates));
        }

        $byMc = Product::find()->productId($n)->one();
        if ($byMc !== null) {
            $candidates[] = (string) $byMc->id;
        }

        return array_values(array_unique($candidates));
    }

    /**
     * @param list<mixed> $hits
     * @return list<array{title: string, id: int|string, item_id: int, url: string, category_id: mixed, image?: string}>
     */
    private function mapHitsToProductRows(array $hits, int $max): array
    {
        $lookup = $this->craftProductLookupForRecommendHits($hits);

        $out = [];
        foreach ($hits as $hit) {
            if (!is_array($hit)) {
                continue;
            }

            $craft = $this->resolveCraftProductForRecommendHit($hit, $lookup);
            $title = $this->pickHitTitle($hit);
            $url = $this->normalizeRecommendHitUrl($this->pickHitUrl($hit));
            if (($title === '' || $url === '') && $craft !== null) {
                if ($title === '') {
                    $title = trim((string) ($craft->displayTitle ?? $craft->title ?? ''));
                }
                if ($url === '') {
                    $url = $this->normalizeRecommendHitUrl(trim((string) ($craft->url ?? '')));
                }
            }
            if ($title === '' || $url === '') {
                continue;
            }

            $objectId = $hit['objectID'] ?? $hit['objectId'] ?? '';
            $objectId = $objectId !== '' ? (string) $objectId : '';
            $productId = $hit['productId'] ?? null;

            $displayId = $productId !== null && $productId !== '' ? $productId : $objectId;
            if ($craft !== null) {
                if ($displayId === null || $displayId === '') {
                    $displayId = $craft->productId ?? $craft->id;
                } elseif (($displayId === $objectId || $displayId === '') && $craft->productId) {
                    $displayId = $craft->productId;
                }
            }
            if ($displayId === null || $displayId === '') {
                continue;
            }
            $id = is_numeric($displayId) ? (int) $displayId : $displayId;

            $itemId = 0;
            if ($craft !== null) {
                $itemId = (int) $craft->id;
            }
            if ($itemId === 0 && $objectId !== '' && is_numeric($objectId)) {
                $itemId = (int) $objectId;
            }
            if ($itemId === 0 && $productId !== null && $productId !== '' && is_numeric($productId)) {
                $itemId = (int) $productId;
            }
            if ($itemId === 0 && is_numeric($displayId)) {
                $itemId = (int) $displayId;
            }
            if ($itemId === 0) {
                $fallbackKey = (string) ($objectId !== '' ? $objectId : $displayId);
                if ($fallbackKey !== '' && !is_numeric($fallbackKey)) {
                    $itemId = abs(crc32($fallbackKey));
                }
            }
            if ($itemId === 0) {
                continue;
            }

            $categoryId = $this->pickCategoryId($hit);
            if ($categoryId === null && $craft !== null) {
                $cats = $craft->productType->all();
                if ($cats) {
                    $last = end($cats);
                    $categoryId = $last['id'] ?? null;
                }
            }

            $row = [
                'title' => $title,
                'id' => $id,
                'item_id' => $itemId,
                'url' => $url,
                'category_id' => $categoryId,
            ];
            $image = $this->pickHitImageUrl($hit, $craft);
            if ($image !== null && $image !== '') {
                $row['image'] = $image;
            }

            $out[] = $row;
            if (count($out) >= $max) {
                break;
            }
        }

        return $out;
    }

    /**
     * Batch-load storefront products for Algolia recommend hits (often objectID-only for looking-similar).
     *
     * @param list<mixed> $hits
     * @return array{byElementId: array<int, Product>, byProductId: array<int, Product>, bySlug: array<string, Product>}
     */
    private function craftProductLookupForRecommendHits(array $hits): array
    {
        $elementIds = [];
        $productIds = [];
        $slugs = [];
        foreach ($hits as $hit) {
            if (!is_array($hit)) {
                continue;
            }
            $oid = $hit['objectID'] ?? $hit['objectId'] ?? null;
            if ($oid !== null && $oid !== '') {
                if (is_numeric($oid)) {
                    $elementIds[] = (int) $oid;
                    $productIds[] = (int) $oid;
                } else {
                    $slugs[] = trim((string) $oid);
                }
            }
            $pid = $hit['productId'] ?? null;
            if ($pid !== null && $pid !== '' && is_numeric($pid)) {
                $productIds[] = (int) $pid;
            }
        }
        $elementIds = array_values(array_unique(array_filter($elementIds)));
        $productIds = array_values(array_unique(array_filter($productIds)));
        $slugs = array_values(array_unique(array_filter($slugs)));

        $byElementId = [];
        $byProductId = [];
        $bySlug = [];

        if ($elementIds !== []) {
            foreach (Product::find()->filterRestrictedAccess()->id($elementIds)->with(['productType', 'productFeaturedImage'])->all() as $p) {
                $byElementId[(int) $p->id] = $p;
            }
        }
        if ($productIds !== []) {
            foreach (Product::find()->filterRestrictedAccess()->productId($productIds)->with(['productType', 'productFeaturedImage'])->all() as $p) {
                $byProductId[(int) $p->productId] = $p;
            }
        }
        if ($slugs !== []) {
            foreach (Product::find()->filterRestrictedAccess()->slug($slugs)->with(['productType', 'productFeaturedImage'])->all() as $p) {
                if ($p->slug !== null && $p->slug !== '') {
                    $bySlug[(string) $p->slug] = $p;
                }
            }
        }

        // Fill lookups for objectIDs that buy-line / permission filters hid (batch restricted query returned no row
        // for those IDs) so Recommend can still render cards from Algolia-backed SKUs.
        $missingEl = array_values(array_diff($elementIds, array_keys($byElementId)));
        $missingPid = array_values(array_diff($productIds, array_keys($byProductId)));
        $missingSlug = array_values(array_diff($slugs, array_keys($bySlug)));

        if ($missingEl !== []) {
            foreach (Product::find()->filterRestrictedAccess(false)->id($missingEl)->with(['productType', 'productFeaturedImage'])->all() as $p) {
                $byElementId[(int) $p->id] = $p;
            }
        }
        if ($missingPid !== []) {
            foreach (Product::find()->filterRestrictedAccess(false)->productId($missingPid)->with(['productType', 'productFeaturedImage'])->all() as $p) {
                $byProductId[(int) $p->productId] = $p;
            }
        }
        if ($missingSlug !== []) {
            foreach (Product::find()->filterRestrictedAccess(false)->slug($missingSlug)->with(['productType', 'productFeaturedImage'])->all() as $p) {
                if ($p->slug !== null && $p->slug !== '') {
                    $bySlug[(string) $p->slug] = $p;
                }
            }
        }

        return ['byElementId' => $byElementId, 'byProductId' => $byProductId, 'bySlug' => $bySlug];
    }

    /**
     * @param array<string, mixed> $hit
     * @param array{byElementId: array<int, Product>, byProductId: array<int, Product>, bySlug: array<string, Product>} $lookup
     */
    private function resolveCraftProductForRecommendHit(array $hit, array $lookup): ?Product
    {
        $byEl = $lookup['byElementId'];
        $byPid = $lookup['byProductId'];
        $bySlug = $lookup['bySlug'];

        $pid = $hit['productId'] ?? null;
        if ($pid !== null && $pid !== '' && is_numeric($pid)) {
            $n = (int) $pid;
            if (isset($byPid[$n])) {
                return $byPid[$n];
            }
        }

        $oid = $hit['objectID'] ?? $hit['objectId'] ?? null;
        if ($oid !== null && $oid !== '') {
            if (is_numeric($oid)) {
                $n = (int) $oid;
                if (isset($byEl[$n])) {
                    return $byEl[$n];
                }
                if (isset($byPid[$n])) {
                    return $byPid[$n];
                }
            } else {
                $slug = trim((string) $oid);
                if ($slug !== '' && isset($bySlug[$slug])) {
                    return $bySlug[$slug];
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $hit
     */
    private function pickHitImageUrl(array $hit, ?Product $craft): ?string
    {
        foreach (['image', 'image_link', 'imageLink', 'image_url', 'imageUrl', 'SM_MAIN_IMAGE', 'PRODUCT_IMAGE_1'] as $key) {
            $v = $hit[$key] ?? null;
            if ($v !== null && $v !== '' && is_string($v)) {
                $s = trim($v);
                if ($s !== '') {
                    return $s;
                }
            }
        }
        if ($craft !== null) {
            $img = $craft->productFeaturedImage->one();
            if ($img !== null) {
                return trim((string) $img->getUrl(['width' => 300]));
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $hit
     */
    private function pickHitTitle(array $hit): string
    {
        foreach (['title', 'name', 'productTitle', 'product_title', 'displayTitle', 'display_title', 'SM_TITLE', 'PRODUCT_NAME'] as $key) {
            $v = $hit[$key] ?? null;
            if ($v !== null && $v !== '') {
                $s = trim((string) $v);
                if ($s !== '') {
                    return $s;
                }
            }
        }

        return '';
    }

    /**
     * @param array<string, mixed> $hit
     */
    private function pickHitUrl(array $hit): string
    {
        foreach (['url', 'permalink', 'link', 'productUrl', 'product_url', 'PRODUCT_URL'] as $key) {
            $v = $hit[$key] ?? null;
            if ($v !== null && $v !== '') {
                $s = trim((string) $v);
                if ($s !== '') {
                    return $s;
                }
            }
        }

        return '';
    }

    /**
     * Algolia examples use site-relative paths without a leading slash (e.g. men/t-shirts/sku).
     */
    private function normalizeRecommendHitUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://') || str_starts_with($url, '/')) {
            return $url;
        }

        return '/' . $url;
    }

    /**
     * @param array<string, mixed> $hit
     */
    private function pickCategoryId(array $hit): mixed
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

    private function createRecommendClient(): ?RecommendClient
    {
        return AlgoliaCredentials::createRecommendClient();
    }

    private function createSearchClient(): ?SearchClient
    {
        return AlgoliaCredentials::createSearchClient();
    }
}
