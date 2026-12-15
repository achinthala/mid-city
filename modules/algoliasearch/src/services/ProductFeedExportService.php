<?php

namespace modules\algoliasearch\services;

use Craft;
use craft\base\Component;
use craft\db\Query;
use craft\elements\Asset;
use craft\elements\Entry;
use craft\helpers\FileHelper;
use craft\models\Site;
use modules\customapi\CustomApiModule;
use modules\customapi\elements\Product;
use modules\midcitycommerce\db\Table;
use yii\base\InvalidArgumentException;

/**
 * Builds the CSV product feed used for Algolia index imports (TrendyMinds CSV / dashboard).
 */
class ProductFeedExportService extends Component
{
    /**
     * Public CSV under web/feeds/ — sibling of web/imager, not under web/assets
     * (gulp/rsync of assets does not wipe it). On ServerPilot, map web/feeds to
     * the same shared folder used for web/imager. Locally it is a normal directory.
     */
    public const DEFAULT_FEED_ALIAS = '@webroot/feeds/algolia-products-feed.csv';

    /**
     * URL path (site base + this) for Algolia Connectors and CP display.
     */
    public const DEFAULT_PUBLIC_URL_PATH = '/feeds/algolia-products-feed.csv';

    /**
     * Shared lock so CLI and CP queue cannot write the CSV at the same time.
     */
    public const GENERATE_MUTEX_NAME = 'algolia-search-product-feed-generate';

    /**
     * Rolling window for {@see loadOrderCountsForProductIds()} — matches
     * {@see \modules\customapi\elements\db\ProductQuery::prepare()} `sortByOrderFrequency()`.
     */
    private const ORDER_FREQUENCY_MONTHS = 3;

    /**
     * CSV header row (must stay aligned with {@see writeRow()}).
     *
     * @return list<string>
     */
    public static function csvHeader(): array
    {
        return [
            'objectID',
            'productId',
            'title',
            'url',
            'status',
            'description',
            'keywords',
            'modelNumber',
            'manufacturer',
            'brand',
            'searchSize',
            'upc',
            'image',
            'category_id',
            'category_label',
            'orderCount',
            // Certification / permission tags (Craft Permission Tags) — filterable in Algolia
            'permission_tag_ids',
            // Craft isNonStock — InstantSearch uses for "No Longer Available" / View Alternates
            'nonstock',
            // Pricing units JSON — InstantSearch ProductCard pack qty / increment / ATC unit
            'uoms',
        ];
    }

    /**
     * Writes the full product feed to a path. Uses a temp file + rename so partial files are not left on failure.
     *
     * @param string $absolutePath Writable filesystem path (normalized).
     * @param int|null $siteId Site to use for URLs, images, and enabled-for-site; null = primary site.
     * @param positive-int $batchSize Element batch size (memory vs. query count).
     * @param callable|null $onProgress Optional `function (int $done, int $total): void` after each batch.
     * @return int Number of product rows written (excluding header).
     */
    public function generateToPath(
        string $absolutePath,
        ?int $siteId = null,
        int $batchSize = 250,
        ?callable $onProgress = null
    ): int {
        if ($batchSize < 1) {
            throw new InvalidArgumentException('batchSize must be at least 1.');
        }

        $site = $siteId !== null
            ? Craft::$app->getSites()->getSiteById($siteId, true)
            : Craft::$app->getSites()->getPrimarySite();

        if (!$site instanceof Site) {
            throw new InvalidArgumentException('Site not found for product feed export.');
        }

        $mutex = Craft::$app->getMutex();
        if (!$mutex->acquire(self::GENERATE_MUTEX_NAME, 0)) {
            throw new \RuntimeException('Algolia product feed generation is already running.');
        }

        try {
            return $this->writeFeedFile($absolutePath, $site, $batchSize, $onProgress);
        } finally {
            $mutex->release(self::GENERATE_MUTEX_NAME);
        }
    }

    /**
     * @param callable|null $onProgress Optional `function (int $done, int $total): void`
     */
    private function writeFeedFile(
        string $absolutePath,
        Site $site,
        int $batchSize,
        ?callable $onProgress
    ): int {
        $dir = dirname($absolutePath);
        $this->ensureFeedOutputDirectory($dir);

        $tmpPath = $absolutePath . '.tmp.' . bin2hex(random_bytes(8));
        $out = fopen($tmpPath, 'wb');
        if ($out === false) {
            throw new InvalidArgumentException("Could not open temp file for writing: {$tmpPath}");
        }

        try {
            fputcsv($out, self::csvHeader());

            $baseQuery = Product::find()
                ->siteId((int) $site->id)
                ->drafts(false)
                ->status(['enabled', 'disabled']);

            $total = (int) (clone $baseQuery)->count();
            if ($onProgress !== null) {
                $onProgress(0, max(0, $total));
            }

            $afterId = 0;
            $rowCount = 0;

            while (true) {
                /** @var Product[] $batch */
                // Do not add `specifications` to ->with(): Table fields are not eager-loadable; Craft then
                // registers an empty eager result for that handle and the real specifications data is shadowed.
                $batch = (clone $baseQuery)
                    ->andWhere(['>', 'elements.id', $afterId])
                    ->orderBy(['elements.id' => SORT_ASC])
                    ->limit($batchSize)
                    ->with(['productFeaturedImage', 'productType', 'permissionTags', 'pricingUnits'])
                    ->all();

                if ($batch === []) {
                    break;
                }

                $productIds = array_map(static fn (Product $p): int => (int) $p->id, $batch);
                $orderCounts = $this->loadOrderCountsForProductIds($productIds);

                foreach ($batch as $p) {
                    $this->writeRow($out, $p, $site, $orderCounts[(int) $p->id] ?? 0);
                    $rowCount++;
                }

                $afterId = (int) $p->id;

                if ($onProgress !== null) {
                    $onProgress($rowCount, max($total, $rowCount));
                }
            }

            if ($onProgress !== null && $rowCount > 0) {
                $onProgress($rowCount, $rowCount);
            }
        } finally {
            fclose($out);
        }

        if (!@rename($tmpPath, $absolutePath)) {
            @unlink($tmpPath);
            throw new InvalidArgumentException("Could not move temp feed to {$absolutePath}");
        }

        return $rowCount;
    }

    /**
     * Resolves a user- or CP-configured path to an absolute filesystem path.
     *
     * @param string $path Empty string falls back to {@see DEFAULT_FEED_ALIAS}.
     */
    public function resolveOutputPath(string $path): string
    {
        $raw = trim($path);
        if ($raw === '') {
            $raw = self::DEFAULT_FEED_ALIAS;
        }

        $resolved = Craft::getAlias($raw, false);
        if ($resolved === false || $resolved === '') {
            throw new InvalidArgumentException("Could not resolve feed path: {$raw}");
        }

        return FileHelper::normalizePath($resolved);
    }

    /**
     * Absolute path for the default nightly feed file.
     */
    public function resolveDefaultFeedPath(): string
    {
        return $this->resolveOutputPath('');
    }

    /**
     * URL path under the site base (e.g. `/feeds/algolia-products-feed.csv`), or null if not under @webroot.
     */
    public function getPublicUrlPath(string $absoluteFeedPath): ?string
    {
        $absoluteFeedPath = FileHelper::normalizePath($absoluteFeedPath);
        $webroot = FileHelper::normalizePath((string) Craft::getAlias('@webroot'));

        if (!str_starts_with($absoluteFeedPath, $webroot . DIRECTORY_SEPARATOR)) {
            return null;
        }

        $relative = ltrim(substr($absoluteFeedPath, strlen($webroot)), DIRECTORY_SEPARATOR);

        return '/' . str_replace(DIRECTORY_SEPARATOR, '/', $relative);
    }

    /**
     * Creates {@see DEFAULT_FEED_ALIAS}'s parent directory when missing.
     *
     * @throws InvalidArgumentException when the console user cannot write under web/feeds/
     */
    private function ensureFeedOutputDirectory(string $dir): void
    {
        $dir = FileHelper::normalizePath($dir);

        if (is_dir($dir)) {
            if (!is_writable($dir)) {
                throw new InvalidArgumentException("Feed directory is not writable: {$dir}");
            }

            return;
        }

        $parent = dirname($dir);
        if (!is_dir($parent)) {
            throw new InvalidArgumentException(
                "Parent directory does not exist: {$parent}. Expected web/ under @webroot."
            );
        }

        if (!is_writable($parent)) {
            throw new InvalidArgumentException(
                "Cannot create feed directory — not writable: {$parent}. "
                . 'Run generate as the ServerPilot app user and ensure web/feeds/ is writable (775).'
            );
        }

        try {
            FileHelper::createDirectory($dir, 0775);
        } catch (\Throwable $e) {
            throw new InvalidArgumentException(
                "Could not create feed directory: {$dir}. " . $e->getMessage(),
                0,
                $e
            );
        }

        if (!is_dir($dir) || !is_writable($dir)) {
            throw new InvalidArgumentException("Feed directory could not be prepared: {$dir}");
        }
    }

    /**
     * Order frequency in the last {@see ORDER_FREQUENCY_MONTHS} months (same SQL as live “Most Popular”).
     *
     * @param list<int> $productIds Craft product element IDs (`entries.id`).
     * @return array<int, int> element id => count
     */
    private function loadOrderCountsForProductIds(array $productIds): array
    {
        $productIds = array_values(array_unique(array_filter(
            array_map(static fn ($id): int => (int) $id, $productIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($productIds === []) {
            return [];
        }

        $since = date('Y-m-d H:i:s', strtotime('-' . self::ORDER_FREQUENCY_MONTHS . ' months'));

        $rows = (new Query())
            ->select(['li.itemId', 'orderCount' => 'COUNT([[o.id]])'])
            ->from(['li' => Table::LINEITEMS])
            ->leftJoin(
                ['o' => Table::ORDERS],
                '[[o.id]] = [[li.orderId]] AND [[o.orderDate]] >= :since',
                [':since' => $since]
            )
            ->where(['li.itemId' => $productIds])
            ->groupBy(['li.itemId'])
            ->all();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['itemId']] = (int) $row['orderCount'];
        }

        return $map;
    }

    /**
     * @param resource $out
     */
    private function writeRow($out, Product $p, Site $site, int $orderCount): void
    {
        $rich = $p->productDescription;
        $description = '';
        if ($rich !== null && $rich !== '') {
            $html = is_string($rich)
                ? $rich
                : (is_object($rich) && method_exists($rich, 'getHtml') ? $rich->getHtml() : (string) $rich);
            $description = strip_tags($html);
            $description = html_entity_decode($description, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $description = preg_replace('/\s+/u', ' ', trim($description));
        }

        /** @var Asset|null $image */
        // Featured image, or global productSettings placeholder (same as live ProductSearch).
        // Raw asset URL only — no ImagerX (keeps full-catalog generate fast).
        $image = $p->productFeaturedImage->one() ?? $this->defaultProductImage();
        $imageUrl = '';
        if ($image instanceof Asset) {
            $imageUrl = (string) $image->getUrl();
            if ($imageUrl !== '' && !preg_match('#^https?://#i', $imageUrl)) {
                $imageUrl = rtrim((string) $site->getBaseUrl(), '/') . '/' . ltrim($imageUrl, '/');
            }
        }

        $categoryIdCell = $this->productTypeCategories()->formatLeafIdsForCsv($p);
        $categoryLabelCell = $this->productTypeCategories()->formatLeafLabelsForCsv($p);

        $rowStatus = 'enabled';
        if (!$p->enabled || !$p->getEnabledForSite($site->id)) {
            $rowStatus = 'disabled';
        } elseif ($p->getStatus() !== Entry::STATUS_LIVE) {
            $rowStatus = 'disabled';
        }

        $productUrl = (string) $p->getUrl();
        if ($productUrl !== '' && !preg_match('#^https?://#i', $productUrl)) {
            $productUrl = rtrim((string) $site->getBaseUrl(), '/') . '/' . ltrim($productUrl, '/');
        }

        $brandFromSpecs = self::specificationValueByNames($p, ['Brand', 'Manufacturer']);
        if ($brandFromSpecs === '') {
            $brandFromSpecs = (string) ($p->manufacturer ?? '');
        }

        $searchSizeFromSpecs = self::specificationValueByNames($p, ['Search Size']);
        if ($searchSizeFromSpecs === '') {
            $rawSizes = trim((string) ($p->searchSizes ?? ''));
            $searchSizeFromSpecs = $rawSizes === '' ? '' : (string) preg_replace('/\s*,\s*/', ', ', $rawSizes);
        }
        if ($searchSizeFromSpecs === '') {
            $searchSizeFromSpecs = self::specificationValueByNames($p, ['Size']);
        }

        fputcsv($out, [
            (string) $p->id,
            $p->productId !== null && $p->productId !== '' ? (string) (int) $p->productId : '',
            (string) $p->getDisplayTitle(),
            $productUrl,
            $rowStatus,
            $description,
            (string) ($p->productSearchableKeywords ?? ''),
            (string) ($p->modelNumber ?? ''),
            (string) ($p->manufacturer ?? ''),
            $brandFromSpecs,
            $searchSizeFromSpecs,
            (string) ($p->upc ?? ''),
            $imageUrl,
            $categoryIdCell,
            $categoryLabelCell,
            $orderCount,
            $this->formatPermissionTagIdsForCsv($p),
            $p->isNonStock ? '1' : '0',
            $this->formatUomsForCsv($p),
        ]);
    }

    /**
     * JSON array of pricing units in ProductSearch shape for InstantSearch ProductCard:
     * `[{"label":"ea (1)","value":{"um":"ea","qty":1,"increment":1}}, ...]`
     * Map the CSV column as **json** in the Algolia connector.
     */
    private function formatUomsForCsv(Product $p): string
    {
        try {
            $units = Product::getAvailablePricingUnits($p);
        } catch (\Throwable $e) {
            $units = Product::DEFAULT_UOMS;
        }

        if (!is_array($units) || $units === []) {
            $units = Product::DEFAULT_UOMS;
        }

        // Same shape as ProductSearch /api/products (customapi ProductsService).
        // Units may be arrays or Matrix/Nested Entry blocks (ArrayAccess).
        $mapped = [];
        foreach ($units as $unit) {
            if (is_array($unit) || $unit instanceof \ArrayAccess) {
                $um = (string) ($unit['unit'] ?? 'ea');
                $qty = (int) ($unit['qty'] ?? 1);
                $increment = (int) ($unit['increment'] ?? 1);
            } elseif (is_object($unit)) {
                $um = (string) ($unit->unit ?? 'ea');
                $qty = (int) ($unit->qty ?? 1);
                $increment = (int) ($unit->increment ?? 1);
            } else {
                continue;
            }
            if ($qty < 1) {
                $qty = 1;
            }
            if ($increment < 1) {
                $increment = 1;
            }
            $mapped[] = [
                'label' => $um . ' (' . $qty . ')',
                'value' => [
                    'um' => $um,
                    'qty' => $qty,
                    'increment' => $increment,
                ],
            ];
        }

        if ($mapped === []) {
            $mapped[] = [
                'label' => 'ea (1)',
                'value' => [
                    'um' => 'ea',
                    'qty' => 1,
                    'increment' => 1,
                ],
            ];
        }

        return (string) json_encode($mapped, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * JSON array of Craft Product Certification Tag element IDs for Algolia filtering
     * (e.g. `[12,45]` or `[]`). Mark `permission_tag_ids` as filterable / `filterOnly` in Algolia.
     */
    private function formatPermissionTagIdsForCsv(Product $p): string
    {
        $rawIds = $p->permissionTags->ids();
        if ($rawIds instanceof \Illuminate\Support\Collection) {
            $rawIds = $rawIds->all();
        } elseif (!is_array($rawIds)) {
            $rawIds = $rawIds ? (array) $rawIds : [];
        }

        $ids = array_values(array_map('intval', $rawIds));
        if ($ids === []) {
            return '[]';
        }

        return (string) json_encode($ids, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function productTypeCategories(): ProductTypeCategoryService
    {
        /** @var \modules\algoliasearch\AlgoliaSearchModule $module */
        $module = Craft::$app->getModule('algolia-search');

        return $module->productTypeCategories;
    }

    /**
     * Global productSettings featured image — same fallback as live ProductSearch listings.
     * Resolved once per feed run via ProductsService cache.
     */
    private function defaultProductImage(): ?Asset
    {
        $module = Craft::$app->getModule('custom-api');
        if (!$module instanceof CustomApiModule) {
            return null;
        }

        return $module->products->getDefaultProductImage();
    }

    /**
     * @param list<string> $specNames Try in order; first matching row with a non-empty value wins.
     */
    private static function specificationValueByNames(Product $p, array $specNames): string
    {
        $rows = $p->getFieldValue('specifications');
        if (!is_array($rows) || $rows === []) {
            return '';
        }

        foreach ($specNames as $specName) {
            $want = mb_strtolower(trim($specName));
            if ($want === '') {
                continue;
            }
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $label = self::specificationRowLabel($row);
                if ($label === '' || mb_strtolower($label) !== $want) {
                    continue;
                }
                $value = self::specificationRowValue($row);
                if ($value !== '') {
                    return $value;
                }
            }
        }

        return '';
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function specificationRowLabel(array $row): string
    {
        $name = $row['name'] ?? $row['col1'] ?? '';

        return trim((string) $name);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function specificationRowValue(array $row): string
    {
        $value = $row['value'] ?? $row['col2'] ?? '';

        return trim((string) $value);
    }
}
