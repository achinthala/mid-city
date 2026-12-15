<?php

namespace modules\algoliasearch\controllers;

use Craft;
use craft\helpers\Queue;
use craft\web\Controller;
use modules\algoliasearch\queue\jobs\GenerateProductFeed;
use modules\algoliasearch\services\ProductFeedExportService;
use yii\web\Response;

/**
 * CP page to queue Algolia product CSV generation.
 */
class ProductFeedController extends Controller
{
    public function actionIndex(): Response
    {
        $this->requireAdmin(false);

        $module = Craft::$app->getModule('algolia-search');
        $feed = $module->productFeed;

        $feedStorageAlias = ProductFeedExportService::DEFAULT_FEED_ALIAS;
        $feedPublicUrlPath = ProductFeedExportService::DEFAULT_PUBLIC_URL_PATH;
        $feedPublicUrl = null;
        $feedGeneratedAt = null;

        try {
            $absolute = $feed->resolveOutputPath('');
            $feedPublicUrlPath = $feed->getPublicUrlPath($absolute) ?? $feedPublicUrlPath;
            $primarySite = Craft::$app->getSites()->getPrimarySite();
            if ($primarySite !== null && $feedPublicUrlPath !== null) {
                $feedPublicUrl = rtrim((string) $primarySite->getBaseUrl(), '/') . $feedPublicUrlPath;
            }
            if (is_file($absolute)) {
                $mtime = filemtime($absolute);
                if ($mtime !== false) {
                    $tzName = Craft::$app->getTimeZone();
                    $dt = (new \DateTimeImmutable('@' . $mtime))->setTimezone(new \DateTimeZone($tzName));
                    $feedGeneratedAt = $dt->format('n/j/Y g:i A T') . ' (' . $tzName . ')';
                }
            }
        } catch (\Throwable) {
            // Fall back to constants above.
        }

        return $this->renderTemplate('algolia-search/product-feed/index', [
            'feedStorageAlias' => $feedStorageAlias,
            'feedPublicUrlPath' => $feedPublicUrlPath,
            'feedPublicUrl' => $feedPublicUrl,
            'feedGeneratedAt' => $feedGeneratedAt,
            'selectedSubnavItem' => 'product-feed',
        ]);
    }

    /**
     * Queue the same CSV export as `php craft algolia-search/product-feed/generate`.
     */
    public function actionGenerate(): ?Response
    {
        $this->requireAdmin(false);
        $this->requirePostRequest();

        $lockKey = GenerateProductFeed::QUEUE_LOCK_CACHE_KEY;
        if (!Craft::$app->getCache()->add($lockKey, 1, 3600)) {
            $this->setFailFlash('Algolia product feed generation is already queued or running.');
            return $this->redirectToPostedUrl();
        }

        Queue::push(new GenerateProductFeed(), ttr: 3600);

        $this->setSuccessFlash('Algolia product feed generation queued. Watch progress under Utilities → Queue.');
        return $this->redirectToPostedUrl();
    }
}
