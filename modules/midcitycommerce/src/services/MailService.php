<?php
    namespace modules\midcitycommerce\services;

    use Carbon\Carbon;
    use Craft;
    use craft\base\Component;
    use craft\elements\User;
    use craft\helpers\App;
    use craft\helpers\UrlHelper;
    use craft\mail\Message;
    use craft\web\View;
    use modules\midcitycommerce\CommerceModule;
    use modules\midcitycommerce\elements\Order;

    class MailService extends Component {
        
        public function sendOrderConfirmation(Order $order) {

            // Extract the base domain name from the site URL
            $siteUrl = UrlHelper::siteUrl();
            $baseDomain = parse_url($siteUrl, PHP_URL_HOST);


            // set FROM address
            //$fromEmail = 'weborder@' . $baseDomain;
            $fromEmail = 'weborder@mid-city.com';


            // set SUBJECT
            $subject = "Order Confirmation #$order->eclipseOid - Mid-City Supply";

            // append info if not production environment
            if (App::env('CRAFT_ENVIRONMENT') !== 'production') {
                $subject .= " (" . App::env('CRAFT_ENVIRONMENT')  ." environment)";
            }

            
            $message = new Message();

            $bcc = App::env('ORDER_CONFIRMATION_BCC');
            if ($bcc) $message->setBcc($bcc);

            $message
                ->setTo($order->email)
                ->setFrom($fromEmail)
                ->setSubject($subject)
                ->setHtmlBody(Craft::$app->getView()->renderTemplate('emails/_orderConfirmation', [
                    'order' => $order,
                ], View::TEMPLATE_MODE_SITE))
                ->send();
            
        }

        public function sendSearchLogs() {

            // get date for TODAY
            $currentDate = Carbon::now()->toDateString();
            $filename = "mid-city-search-$currentDate.log";

            // Path to the logfile
            $logfilePath = Craft::getAlias("@storage/logs/$filename");

            // Check if the logfile exists
            if (!file_exists($logfilePath)) {
                // Log an error if the logfile doesn't exist
                error_log('Logfile not found at ' . $logfilePath);
                Craft::error('Logfile not found at ' . $logfilePath);
                return;
            }
            
            // Get the content of the logfile
            $logfileContent = file_get_contents($logfilePath);

            $searchData = $this->parseSearchLogLines($logfileContent);

            $csvData = $this->generateSearchQueryCSV($searchData['user_searches'] ?? []);

            // Extract the base domain name from the site URL
            $siteUrl = UrlHelper::siteUrl();
            $baseDomain = parse_url($siteUrl, PHP_URL_HOST);


            // set FROM address
            $fromEmail = 'serverlogs@' . $baseDomain;


            // set SUBJECT
            $subject = "Mid-City Website Search Logs - $currentDate";
            
            $message = new Message();

            $developerEmail = 'developers@edencreative.co';

            // get to emails from global set
            $emailSettings = Craft::$app->getGlobals()->getSetByHandle('emailSettings');
            $toEmails = $emailSettings->searchLogEmailList ?? [];
            $toEmails = array_map(fn($row) => $row['email'] ?? null, $toEmails);
            $toEmails = array_filter($toEmails, fn($email) => !!$email);
            
            if (count($toEmails)) {
                $bcc = $developerEmail;
            } else {
                $toEmails = [$developerEmail];
                $bcc = null;
            }
            
            $message
                ->setTo($toEmails)
                ->setBcc($bcc)
                ->setFrom($fromEmail)
                ->setSubject($subject)
                ->attachContent($logfileContent, [
                    'fileName' => $filename,
                    'contentType' => 'text/plain',
                ])
                ->attachContent($csvData, [
                    'fileName' => 'no-result-searches.csv',
                    'contentType' => 'text/csv',
                ])
                ->setHtmlBody(Craft::$app->getView()->renderTemplate('emails/_searchLogs', [
                    'logDate' => $currentDate,
                    'searchData' => $searchData
                ], View::TEMPLATE_MODE_SITE))
                ->send();
            

        }

        /**
         * @param   string  $fileContents   raw file data
         * @return  array   parameters 'total', 'total_page', 'total_searchbar', 'most_common'(array)
         */
        private function parseSearchLogLines($fileContents): array {
            
            // variables for tracking
            $skipNextLine = false;
            $totalPageSearches = 0;
            $totalSearchBarSearches = 0;
            $wordCount = [];
            $noResultSearches = [];
            $userSearches = [];

            
            $lines = explode("\n", $fileContents);
            foreach($lines as $lineContent) {
                if ($skipNextLine) {
                    $skipNextLine = false;
                    continue;
                }


                $splitText = explode("search:", $lineContent, 2);
                $searchedText = trim($splitText[1] ?? '');
                // error_log($searchedText);
                $searchedWords = explode(" ", $searchedText);

                // username
                preg_match("/\B@[^\s]+@\B/", $splitText[0], $matches);
                $username = $matches[0] ?? "";
                $username = preg_replace("/^@|@$/", "", $username);
                if ($username && !isset($userSearches[$username])) {
                    $user = User::find()
                        ->username($username)
                        ->select(['id', 'fullName', 'email'])
                        ->with(['customerAccount' => ['eclipse_id']])
                        ->one();

                    $userSearches[$username] = [
                        'user' => [
                            'username' => $username,
                            'full_name' => $user?->fullName,
                            'id' => $user?->id,
                            'customer_account_id' => $user?->customerAccount->one()?->eclipse_id,
                            'email' => $user?->email,
                        ],
                        'username' => $username,
                        'page_searches' => 0,
                        'searchbar_searches' => 0,
                        'no_result_searches' => []
                    ];
                }


                foreach($searchedWords as $word) {
                    if (!$word) continue;
                    $word = strtolower($word);
                    if (!isset($wordCount[$word])) {
                        $wordCount[$word] = [
                            'key' => $word, //need to store this separately to make numbered keys work with sorting later
                            'value' => 0
                        ];
                    }
                    $wordCount[$word]['value']++;
                }


                if (str_contains( $lineContent, " page search: " )) {
                    $totalPageSearches++;
                    $skipNextLine = true; //we have double records of these
                    if ($username) $userSearches[$username]['page_searches']++;
                } elseif (str_contains( $lineContent, " search: ")) {
                    $totalSearchBarSearches++;
                    if ($username) $userSearches[$username]['searchbar_searches']++;
                } elseif (str_contains( $lineContent, " no results for: ")) {
                    $search = explode(" no results for: ", $lineContent);
                    if (!in_array($search[1], $noResultSearches)) {
                        $noResultSearches[] = $search[1];
                    }
                    if ($username && !in_array($search[1], $userSearches[$username]['no_result_searches'])) $userSearches[$username]['no_result_searches'][] = $search[1];
                }
            }



            usort( $wordCount, fn ($a, $b) => $a['value'] > $b['value'] ? -1:1 );

            return [
                'total' => $totalPageSearches + $totalSearchBarSearches,
                'total_page' => $totalPageSearches,
                'total_searchbar' => $totalSearchBarSearches,
                'no_result_searches' => $noResultSearches,
                'word_count' => $wordCount,
                'user_searches' => $userSearches
            ];

        }

        /**
         * @param   array   $data
         * @return  string|false
         */
        private function generateSearchQueryCSV(array $data): mixed {

            usort($data, function($a, $b) {
                $customerIdA = $a['user']['customer_account_id'] ?? null;
                $customerIdB = $b['user']['customer_account_id'] ?? null;

                // sort by customer id first
                if ( $customerIdA != $customerIdB ) {
                    return $customerIdA > $customerIdB ? 1:-1;
                }

                // then sort by username
                return strcasecmp($a['username'], $b['username']);
            });

            $csvData = '';

            // Create a temporary memory stream
            $tempStream = fopen('php://temp', 'r+');

            // Write CSV headers (change this according to your log data)
            fputcsv($tempStream, ['Username:', 'Full Name:', 'Customer ID', 'Search:']);

            // Write log data rows
            foreach ($data as $dataRow) {
                foreach($dataRow['no_result_searches'] as $search) {
                    fputcsv($tempStream, [
                        $dataRow['username'],
                        $dataRow['user']['full_name'] ?? "",
                        $dataRow['user']['customer_account_id'] ?? "",
                        $search
                    ]);
                }
            }

            // Rewind the stream and capture the content as a string
            rewind($tempStream);
            $csvData = stream_get_contents($tempStream);

            // Close the memory stream
            fclose($tempStream);

            return $csvData;            
        }

    }
?>