<?php

namespace modules\customeraccounts\services;

use Craft;
use craft\base\Component;
use craft\base\Event;
use craft\feedme\events\FeedDataEvent;
use craft\feedme\services\DataTypes;
use modules\customeraccounts\elements\CustomerAccount;
use modules\eclipse\services\EclipseService;

/**
 * 
 */
class AccountImportService extends Component {
    
    public function loadEventHandlers() {


        Event::on(DataTypes::class, DataTypes::EVENT_AFTER_PARSE_FEED, function(FeedDataEvent $event) {
            $convertedUrl = Craft::getAlias($event->url);

            if ( !str_starts_with( $convertedUrl, EclipseService::eclipseBaseApi() . "/Customers") ) return;


            $event->response['data'] = array_map(function($result) {

                // check for correct data available
                if (empty($result['id']) || empty($result['shipToLists'])) return $result;


                // get ship to IDs from array of objects, skip current account ID
                $shipToIds = [];
                foreach($result['shipToLists'] as $shipto) {
                    if (!empty($shipto['shipToId']) && $shipto['shipToId'] != $result['id']) {
                        $shipToIds[] = $shipto['shipToId'];
                    }
                }

                $accountIds = [];
                if (!empty($shipToIds)) {
                    error_log("Account has related accounts: " . $result['id']);

                    $accountIds = CustomerAccount::find()
                    ->eclipseId($shipToIds)
                    ->select('id')
                    ->asArray()
                    ->column();
                }

                $result['shipToLists'] = $accountIds;

                return $result;

            }, $event->response['data']);
        });
    }
}