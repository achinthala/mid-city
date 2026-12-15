<?php

namespace modules\eclipse\services;

use Carbon\Carbon;
use Craft;
use craft\db\Query;
use craft\feedme\Plugin as FeedMePlugin;
use DateTime;
use yii\base\Component;

class FeedmeService extends Component
{

    const DEFAULT_PAGINATION_TOTAL = 100;

    //============= EVENTS =============//
    // this happens after replacing the normal feed query with the eclipse results
    const EVENT_AFTER_FETCH_ECLIPSE_FEED = 'onAfterFetchEclipseFeed';
    //==================================//

    /**
     * 
     */
    public function parseUrl(string $url): string {

        // dynamic methods
        if (preg_match_all("/={([^}]+)}/", $url, $matches, PREG_SET_ORDER)) {
            foreach($matches as $match) {
                $url = str_replace($match[0], "=" . $this->dynamicPropertyReplacement($match[1]), $url);
            }
        }

        $url = str_replace("sort=+", "sort=%2B", $url);

        return $url;
    }

    /**
     * @param   object  $data    return object from eclipse api (passed by reference)
     * @param   string  $baseUrl the url of the previous request
     * @return  object           returns the supplied data, with an attached next pagination url in the metadata
     */
    public function applyPaginationUrl(object &$data, string $baseUrl): void {

        if (!isset($data->metadata)) return;
        // if (!$data?->results) return;

        $paginationUrl = null;
        if (!!$data?->results && count($data->results) >= $data->metadata->pageSize) {
            // full page of results - we need to build the next url

            $nextStart = $data->metadata->startIndex + $data->metadata->pageSize;
            $paginationUrl = $this->applyQuery($baseUrl, 'startIndex', $nextStart);

        } else {
            // Did not fill the total page size - this is the last page, and pagination url should be null
            // Do nothing.
        }

        // $paginationUrl = $this->includeTotalItems($paginationUrl);
        $data->metadata = (object)array_merge(
            (array) $data->metadata ?? [],
            [
                'pagination_url' => $paginationUrl
            ]
        );
    }


    /**
     * @param   object  $data   return object from eclipse api (passed by reference)
     * @param   string  $key    what property to filter by
     * @param   mixed   $value  filter for this value
     */
    public function filterResponses(object &$data, string $key, mixed $value): void {

        if (!$data->results || !count($data->results)) return;

        $data->results = array_values(array_filter($data->results, function($res) use ($key, $value) {
            return $value == $res->{$key} ?? null;
        }));
    }
    
    /**
     * Add a new query (or update an existing one) based on a provided key and value
     * @param   string      $url    full url
     * @param   string      $key    query key
     * @param   string|int  $val    query value
     * @return  string              return the provided url with the updated query key/value
     */
    private function applyQuery(string $url, string $key, string|int $val): string {

        $pattern = "/&?$key=[^&]+/";
        $query = "$key=$val";


        if (preg_match($pattern, $url)) {
            // replace startIndex with new value
            return preg_replace($pattern, "&$query", $url);
        } elseif ( str_contains($url, "?")) {
            // add to url query
            return $url . "&" . $query;
        } else {
            // begin url query
            return $url . "?" . $query;
        }
    }

    /**
     * Cache the last run url value for a feed to remember later in the process
     */
    public function cacheLastRunUrl(int $feedId, string $url, DateTime $time): void {

        // We've been having random misfires on caching and retrieving these timestamps. Allow continued attempts until there's a confirmed success.
        $value = null;
        $maxAttempts = 10;
        $attemptCount = 0;

        while (!$value && $attemptCount < $maxAttempts) {
            $attemptCount++;
            Craft::$app->cache->set($this->lastRunCacheKey($feedId, $url), $time, 30);
            $value = Craft::$app->cache->get($this->lastRunCacheKey($feedId, $url));
        }
    }

    /**
     * Get last run cache based on feed ID and url
     */
    public function getLastRunCache(int $feedId, string $url): ?DateTime {
        /** @var ?DateTime $value */
        $value = Craft::$app->cache->get($this->lastRunCacheKey($feedId, $url));

        if (!$value) return null;
        return $value;
    }

    /**
     * 
     */
    public function saveLastRanDate(string $url, ?DateTime $time = null) {
        // dynamic methods
        if (preg_match_all("/={([^}]+)}/", $url, $matches, PREG_SET_ORDER)) {
            // check all values enclosed in brackets
            foreach($matches as $match) {
                $str = $match[1];
                $arr = explode(':', $str);
                // if the value starts with 'last:' -> save the name of the matching value
                if (count($arr) > 1 && $arr[0] == 'last') {
                    $this->_saveLastDate($arr[1], $time);
                }
            }
        }
    }


    private function lastRunCacheKey(int $feedId, string $url) {
        return "mccommerce:FeedMeLastRunUrl:$feedId-$url";
    }


    /**
     * Ensure that the query string has includeTotalItems=true
     * @param   string  $url
     * @return  string  $url
     */
    private function includeTotalItems(string $url): string {
        return $this->applyQuery($url, 'includeTotalItems', "true");
    }


    /**
     * Rules for replacing dynamic properties from url
     * @param   string  $property
     * @return  string
     */
    private function dynamicPropertyReplacement(string $property): string {
        $result = "";
        
        if (count(explode(':', $property)) > 1) {
            $props = explode(':', $property);
            $key = $props[0];
            $val = $props[1];

            switch($key) {
                case 'date':
                    // GET DATE
                    $date = date('Y-m-d', strtotime($val)); // Get date based on query value (yesterday = "-1 day")
                    $datetime = new DateTime("$date 00:00:00"); // Create a new DateTime object for yesterday at midnight
                    $timestamp = $datetime->format(DateTime::ATOM); // Format the DateTime object in ISO8601 format
                    $result = $timestamp;
                    break;
                case 'last':
                    $result = $this->_getLastDate($val);
                    break;
                default:
                    $result = '';
            }
        } else {
            if ($property == 'now') {
                $now = new DateTime("now");
                $timestamp = $now->format(DateTime::ATOM); // Format the DateTime object in ISO8601 format
                $result = $timestamp;
            }
        }

        return $result;
    }

    private function _getLastDate(string $name) {
        
        $lastDate = (new Query())
            ->from('eclipse_feed_dates')
            ->where(['name' => $name])
            ->one();

        if (!$lastDate) {
            $date = new DateTime('-1 week');
            return $date->format(DateTime::ATOM);
        }

        $date = new DateTime($lastDate['last']);

        return $date->format(DateTime::ATOM);
    }

    private function _saveLastDate(string $name, ?DateTime $time = null) {

        $lastRunTime = $time ?? new DateTime('-1 minute');
        $value = Carbon::parse($lastRunTime);

        $lastDate = (new Query())
            ->from('eclipse_feed_dates')
            ->where(['name' => $name])
            ->one();

        if ($lastDate) {
            // entry for this name exists, update the value
            Craft::$app->db->createCommand()
                ->update('{{%eclipse_feed_dates}}', ['last' => $value], ['id' => $lastDate['id']])
                ->execute();

            FeedMePlugin::info("ECLIPSE FEED DATES: last:$name updated from " . $lastDate['last'] . " to $value");

        } else {
            // create new entry info for this feed name
            Craft::$app->db->createCommand()
                ->insert('{{%eclipse_feed_dates}}', [
                    'name' => $name,
                    'last' => $value
                ])
                ->execute();

            FeedMePlugin::info("ECLIPSE FEED DATES: last:$name updated from null to $value");
        }
    }

}