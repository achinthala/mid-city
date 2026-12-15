<?php

namespace modules\midcitycommerce\console\controllers;

use craft\console\Controller;
use craft\helpers\Console;
use modules\midcitycommerce\services\MailService;
use yii\console\ExitCode;

/**
 * 
 */
class MailController extends Controller {

    public $defaultAction = 'help';

    /**
     * Send the most recent search log file
     * Run with the following command: php craft commerce/mail/send-search-logs
     */
    public function actionSendSearchLogs(?string $date = null): int {
        $ms = new MailService();
        $ms->sendSearchLogs();

        return ExitCode::OK;
    }



    /**
     * Output description to terminal
     * Run with the following command: php craft commerce/mail/help
     */
    public function actionHelp(): int
    {
        $this->stdout("****************************\n", Console::FG_GREEN);
        $this->stdout("MC Mail Command\n", Console::FG_GREEN);
        $this->stdout("****************************\n\n", Console::FG_GREEN);
        $this->stdout("Options:\n\n", Console::FG_GREEN);

        $this->stdout("send-search-logs: php craft commerce/mail/send-search-logs <\?date>", Console::FG_GREEN);
        $this->stdout("  -send the most recent search log file\n\n", Console::FG_GREEN);

        return ExitCode::OK;
    }
}