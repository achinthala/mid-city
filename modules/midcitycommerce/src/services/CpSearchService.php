<?php

namespace modules\midcitycommerce\services;

use Craft;
use craft\elements\db\ElementQuery;
use craft\services\Search;

/**
 * Craft's ElementQuery only takes the cached, scored searchElements() path when
 * `orderBy['score']` is set; otherwise it falls back to re-running the raw, uncached
 * MATCH() subquery directly (see ElementQuery::_applySearchParam()). The CP element
 * index's "count-elements" action doesn't sort (it just counts), so it always hits that
 * slow, uncached path even though "get-elements" (sorted by score while searching) doesn't.
 *
 * shouldCallSearchElements() is the extension point Craft provides for exactly this -
 * force the cached/scored path for any CP search, regardless of sort order.
 *
 * Note: after shouldCallSearchElements() returns true, Craft unconditionally reads
 * `$this->orderBy['score']` (ElementQuery ~3468). CP count requests often have an
 * empty/null orderBy, which triggers "Undefined array key score" — so we ensure
 * the key exists without making score the primary sort when another sort is set.
 */
class CpSearchService extends Search
{
    public function shouldCallSearchElements(ElementQuery $elementQuery): bool
    {
        if (empty($elementQuery->search) || !Craft::$app->getRequest()->getIsCpRequest()) {
            return false;
        }

        if ($elementQuery->orderBy === null || !is_array($elementQuery->orderBy)) {
            $elementQuery->orderBy = [];
        }

        // Craft always compares orderBy['score'] after this returns true.
        // Append (don't prepend) so an existing sort like title/date stays primary.
        if (!array_key_exists('score', $elementQuery->orderBy)) {
            $elementQuery->orderBy['score'] = SORT_DESC;
        }

        return true;
    }
}
