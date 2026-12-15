<?php

namespace modules\eclipse\console\controllers;

use craft\console\Controller;
use craft\helpers\Console;
use DateTime;
use modules\eclipse\services\FeedDatesService;
use yii\console\ExitCode;


/**
 * 
 */
class FeedDatesController extends Controller {

    public $defaultAction = 'help';


    /**
     * Log a test message
     */
    public function actionTest(): int {

        $this->stdout("\nTest Message\n", Console::FG_GREEN);

        return ExitCode::OK;
    }

    /**
     * Change the last run date for eclipse feed-me syncs
     * Run with the following command: php craft eclipse/feed-dates/update <feedName> <relativeTime>
     * example: php craft eclipse/feed-dates/update orders "-1 day"
     * @param   string  $feedName   examples: orders, customers, products, updateProducts
     * @param   string  $relativeTime   examples: "-1 day", "-12 hours"
     * @return  int
     */
    public function actionUpdate(string $feedName, string $relativeTime): int {

        $fds = new FeedDatesService();

        $lastRun = $fds->getLastDate($feedName);

        if (!$lastRun) {
            $this->stdout("ERROR: last run date not found.\n", Console::FG_RED);
            return ExitCode::UNSPECIFIED_ERROR;
        }

        try {
            $newTime = new DateTime($relativeTime);            
        } catch (\Throwable $e) {
            $this->stdout("ERROR: bad time parameter given. Could not create dateTime object.\n", Console::FG_RED);
            return ExitCode::UNSPECIFIED_ERROR;
        }

        if ($newTime >= $lastRun) {
            $this->stdout("Last run not updated - new time given is more recent than the last run date.\n", Console::FG_RED);
            return ExitCode::OK;
        }

        $fds->setLastDate($feedName, $newTime);

        $now = (new DateTime())->format('d-M-Y H:i:s e');
        $this->stdout("[$now] Success! New time for '$feedName' set to " . $newTime->format(DateTime::ATOM));
        $this->stdout("\n");

        return ExitCode::OK;
    }


    /**
     * Output description to terminal
     * Run with the following command: php craft eclipse/feed-dates/help
     */
    public function actionHelp(): int
    {
        $this->stdout("*******************************\n", Console::FG_GREEN);
        $this->stdout("* Eclipse Feed Dates Commands *\n", Console::FG_GREEN);
        $this->stdout("*******************************\n\n", Console::FG_GREEN);
        $this->stdout("Options:\n\n", Console::FG_GREEN);

        $this->stdout("test: php craft eclipse/feed-dates/test <\?initialOffset>\n", Console::FG_GREEN);
        $this->stdout("  -log a test message to console\n\n", Console::FG_GREEN);

        $this->stdout("update: php craft eclipse/feed-dates/update <feedName> <dateTimeString>\n", Console::FG_GREEN);
        $this->stdout("  -update the last run datetime for a feed. Update will be rejected if the new datetime is more recent than the current value.\n\n", Console::FG_GREEN);


        return ExitCode::OK;
    }
}