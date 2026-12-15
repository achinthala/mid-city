<?php
namespace modules\eclipse\services;


use Carbon\Carbon;
use Craft;
use craft\db\Query;
use craft\feedme\Plugin as FeedMePlugin;
use DateTime;
use yii\base\Component;

class FeedDatesService extends Component {


    /**
     * Get last run date by name
     * @param   string  $name
     * @return  ?DateTime
     */
    public function getLastDate(string $name): ?DateTime {
        
        $lastDate = (new Query())
            ->from('eclipse_feed_dates')
            ->where(['name' => $name])
            ->one();

        if (!$lastDate)  return null;

        return new DateTime($lastDate['last']);
    }


    /**
     * Get last run date by name
     * @param   string      $name
     * @param   ?DateTime   $time
     */
    public function setLastDate(string $name, ?DateTime $time = null) {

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