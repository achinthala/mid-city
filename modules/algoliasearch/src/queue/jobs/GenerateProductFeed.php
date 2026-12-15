<?php

namespace modules\algoliasearch\queue\jobs;

use Craft;
use craft\queue\BaseJob;
use modules\algoliasearch\AlgoliaSearchModule;

/**
 * Full-catalog Algolia CSV export (same work as `php craft algolia-search/product-feed/generate`).
 */
class GenerateProductFeed extends BaseJob
{
    public const QUEUE_LOCK_CACHE_KEY = 'algolia-search:feed-generate-queued';

    public int $batchSize = 250;

    public ?int $siteId = null;

    public function execute($queue): void
    {
        try {
            /** @var AlgoliaSearchModule $module */
            $module = Craft::$app->getModule('algolia-search');
            $feed = $module->productFeed;
            $absolute = $feed->resolveOutputPath('');

            $startedAt = microtime(true);
            Craft::info('Algolia product feed generation started (queue): path=' . $absolute, __METHOD__);

            $count = $feed->generateToPath(
                $absolute,
                $this->siteId,
                $this->batchSize,
                function (int $done, int $total) use ($queue): void {
                    $safeTotal = max(1, $total);
                    $this->setProgress(
                        $queue,
                        min(1, $done / $safeTotal),
                        Craft::t('app', '{step, number} of {total, number} products', [
                            'step' => $done,
                            'total' => $total,
                        ])
                    );
                }
            );

            $elapsedSec = max(0, (int) round(microtime(true) - $startedAt));
            Craft::info(
                'Algolia product feed generation finished (queue): products=' . $count
                . ' elapsed=' . $elapsedSec . 's path=' . $absolute,
                __METHOD__
            );
        } catch (\RuntimeException $e) {
            if (str_contains($e->getMessage(), 'already running')) {
                Craft::warning($e->getMessage(), __METHOD__);
                return;
            }
            throw $e;
        } finally {
            Craft::$app->getCache()->delete(self::QUEUE_LOCK_CACHE_KEY);
        }
    }

    protected function defaultDescription(): ?string
    {
        return 'Generate Algolia product feed CSV';
    }
}
