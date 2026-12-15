<?php

namespace modules\algoliasearch\console\controllers;

use Craft;
use craft\console\Controller;
use craft\helpers\Console;
use modules\algoliasearch\AlgoliaSearchModule;
use yii\console\ExitCode;

/**
 * Nightly (or on-demand) CSV product feed for Algolia index imports.
 *
 * @example php craft algolia-search/product-feed/generate
 * @example php craft algolia-search/product-feed/generate --path=@webroot/feeds/custom-feed.csv
 */
class ProductFeedController extends Controller
{
    public string $path = '';

    public int $batchSize = 250;

    public int $siteId = 0;

    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), ['path', 'batchSize', 'siteId']);
    }

    public function optionAliases(): array
    {
        return array_merge(parent::optionAliases(), [
            'p' => 'path',
        ]);
    }

    /**
     * Writes the product CSV feed for Algolia (same columns as the storefront index expects).
     *
     * Path: `--path` if set, otherwise `@webroot/feeds/algolia-products-feed.csv`.
     * `category_label` (leaf category titles) is the Categories facet field in Algolia.
     * Multi-category products export `category_label` as a JSON array; map that column as **json** in Algolia CSV connector (not string).
     * `orderCount` — orders in the last 3 months (live “Most Popular”); create an Algolia replica sorted by
     * `orderCount` desc and add `Most Popular|your_index_orderCount_desc` in CP InstantSearch Sort by.
     */
    public function actionGenerate(): int
    {
        /** @var AlgoliaSearchModule $module */
        $module = Craft::$app->getModule('algolia-search');
        $feed = $module->productFeed;

        $rawPath = $this->path;
        try {
            $absolute = $feed->resolveOutputPath($rawPath);
        } catch (\Throwable $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);
            return ExitCode::DATAERR;
        }

        $siteId = $this->siteId > 0 ? $this->siteId : null;

        $this->stdout("Writing feed to: {$absolute}\n", Console::FG_GREEN);
        $this->stdout('Feed directory: ' . dirname($absolute) . "\n", Console::FG_CYAN);

        $startedAt = microtime(true);
        Craft::info(
            'Algolia product feed generation started: path=' . $absolute
            . ' batchSize=' . $this->batchSize
            . ' siteId=' . ($siteId ?? 'primary'),
            __METHOD__
        );

        $progressStarted = false;

        try {
            $count = $feed->generateToPath(
                $absolute,
                $siteId,
                $this->batchSize,
                function (int $done, int $total) use (&$progressStarted): void {
                    if (!$progressStarted) {
                        Console::startProgress(0, max(1, $total), 'Exporting products: ');
                        $progressStarted = true;
                    }
                    Console::updateProgress($done, max(1, $total));
                }
            );
        } catch (\Throwable $e) {
            if ($progressStarted) {
                Console::endProgress(false);
            }
            $failedSec = max(0, (int) round(microtime(true) - $startedAt));
            Craft::error(
                'Algolia product feed failed after ' . $this->formatElapsed($failedSec)
                . ' (' . $failedSec . 's): ' . $e->getMessage(),
                __METHOD__
            );
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);
            return ExitCode::UNSPECIFIED_ERROR;
        }

        if ($progressStarted) {
            Console::endProgress();
        }

        $elapsedSec = max(0, (int) round(microtime(true) - $startedAt));
        $elapsedLabel = $this->formatElapsed($elapsedSec);

        Craft::info(
            'Algolia product feed generation finished: products=' . $count
            . ' elapsed=' . $elapsedLabel
            . ' (' . $elapsedSec . 's)'
            . ' path=' . $absolute,
            __METHOD__
        );

        $this->stdout("Done. {$count} products in {$elapsedLabel}.\n", Console::FG_GREEN);

        $publicPath = $feed->getPublicUrlPath($absolute);
        if ($publicPath !== null) {
            $this->stdout("Public URL path: {$publicPath}\n", Console::FG_CYAN);
        }

        return ExitCode::OK;
    }

    /**
     * Human-readable duration (e.g. "4m 32s", "45s") for console + Craft logs.
     */
    private function formatElapsed(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds . 's';
        }

        $minutes = intdiv($seconds, 60);
        $rem = $seconds % 60;
        if ($minutes < 60) {
            return $rem > 0 ? "{$minutes}m {$rem}s" : "{$minutes}m";
        }

        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        return $mins > 0 ? "{$hours}h {$mins}m" : "{$hours}h";
    }
}
