<?php

namespace modules\eclipse\services;

use Carbon\Carbon;
use Craft;
use yii\base\Component;
use craft\helpers\App;
use craft\elements\User;
use craft\db\Query;
use craft\helpers\UrlHelper;
use craft\mail\Message;
use DateTime;
use modules\eclipse\EclipseModule;

class EclipseService extends Component
{

    /**
     * Get the base domain to use for the eclipse api
     * @return string
     */
    public static function eclipseBaseApi(): string
    {
        return App::env('ECLIPSE_API') ?: 'https://igate.mid-city.com:5001';
    }

    // Public Methods
    // =========================================================================

    public function fetchWithToken($url)
    {

        $baseUrl = EclipseService::eclipseBaseApi();

        // confirm this is an eclipse url
        if (!str_starts_with($url, $baseUrl)) {
            throw new \Exception("INVALID URL - must start with " . $baseUrl);
        }

        // strip the basepath out
        if (!str_ends_with($baseUrl, "/")) $baseUrl .= "/";
        $url = str_replace($baseUrl, "", $url);
        // if (str_starts_with($url, "/"))

        return $this->_fetch($url);
    }

    // ====== PRODUCTS ====== //

    /** 
     * @param   array   $ids        product IDs
     * @param   ?int    $pageSize   [optional] pagination size
     * @return  ?object
     */
    public function productSearch(array $ids, ?int $pageSize = 25): ?object
    {
        // if (!$user) $user = $this->_authUser();
        // $customerId = $user->customerAccount->one()->eclipse_id;

        $result = $this->_fetch('Products', [
            'query' => array(
                'pageSize' => $pageSize,
                'id' => $ids,
            ),
        ]);

        return $result;
    }

    /** 
     * @param   int     $id     product ID
     * @param   ?User   $user   [optional] will default to currently logged in user
     * @return  ?object
     */
    public function getProductInventory($id, $user = null): ?object
    {
        if (!$user) $user = $this->_authUser();
        $customerId = $user->customerAccount->one()->eclipse_id;

        $result = $this->_fetch('ProductInventoryInquiry', [
            'query' => array(
                'CustomerId' => $customerId,
                'ConsiderUserAuthBranch' => 'true',
                'ProductId' => $id,
            ),
        ]);

        return $result;
    }

    /** 
     * @param   int[]   $productIds     array of eclipse IDs for products
     * @return  ?array
     */
    public function getProductInventories(array $productIds): array
    {
        if (!count($productIds)) return [];

        $user = $this->_authUser();
        $customerId = $user->customerAccount->one()->eclipse_id;

        $res = $this->_fetch('ProductInventoryMassInquiry', [
            'query' => array(
                'CustomerId' => $customerId,
                'ProductId' => $productIds,
                'pageSize' => count($productIds),
            ),
        ]);

        // EclipseModule::log(json_encode($res));
        // $return = (object)[];
        // foreach ($res->results as $result) {
        //     $return->{$result->productId} = $result->productUnitPrice?->value;
        // }

        return $res->results ?? [];
    }

    /** 
     * @param   int     $id     product ID
     * @param   ?User   $user   [optional] will default to currently logged in user
     * @return  ?object
     */
    public function getProductPriceAndInventory($id, $user = null): ?Object
    {
        if (!$id) return null;

        return $this->getProductPriceAndInventories([$id], $user)[0];
    }


    /** 
     * @param   int[]   $ids    array of product IDs
     * @param   ?User   $user   [optional] will default to currently logged in user
     * @return  ?array
     */
    public function getProductPriceAndInventories(array $ids, $user = null): ?array
    {
        if (!count($ids)) return [];

        if (!$user) $user = $this->_authUser();
        $customerId = $user->customerAccount->one()->eclipse_id;

        $results = $this->_fetchMulti(
            'ProductInventoryPricingInquiry',
            array_map(function ($prodId) use ($customerId) {
                return [
                    'query' => array(
                        'CustomerId' => $customerId,
                        'ConsiderUserAuthBranch' => 'true',
                        'ProductId' => $prodId,
                    ),
                ];
            }, $ids)
        );

        return $results;
    }


    /** 
     * @param   int[]   $ids    product IDs
     * @param   ?User   $user   [optional] will default to currently logged in user
     * @return  array
     */
    public function getProductPrices(array $ids, $user = null): array
    {
        if (!count($ids)) return [];

        if (!$user) $user = $this->_authUser();
        $customerId = $user->customerAccount->one()->eclipse_id;

        $res = $this->_fetch('ProductPricingMassInquiry', [
            'query' => array(
                'CustomerId' => $customerId,
                'ProductId' => $ids,
                'pageSize' => count($ids),
            ),
        ]);

        // $return = (object)[];
        // foreach ($res->results as $result) {
        //     $return->{$result->productId} = $result->productUnitPrice?->value;
        // }

        return $res->results ?? [];
    }

    /**
     * MC-88: fetch mass price + mass inventory concurrently (one curl_multi batch) instead of back-to-back,
     * because the two sequential calls added up to ~11s for 50 products on listing pages.
     * Sends the same requests as getProductPrices() + getProductInventories(); an empty ID list skips that call.
     * Like _fetch(), it refreshes the session token and retries once if the batch fails.
     *
     * @param   array   $priceIds   product IDs to price (may be empty)
     * @param   array   $stockIds   product IDs to check stock for (may be empty)
     * @param   ?User   $user       [optional] will default to currently logged in user
     * @return  array{prices: array, inventories: array}
     */
    public function getProductPricesAndInventoriesMass(array $priceIds, array $stockIds, $user = null): array
    {
        $out = ['prices' => [], 'inventories' => []];
        if (!count($priceIds) && !count($stockIds)) return $out;

        if (!$user) $user = $this->_authUser();
        $customerId = $user->customerAccount->one()->eclipse_id;

        $baseRoute = $this::eclipseBaseApi();
        $requests = [];
        $keys = [];
        foreach ([['prices', 'ProductPricingMassInquiry', $priceIds], ['inventories', 'ProductInventoryMassInquiry', $stockIds]] as [$key, $route, $ids]) {
            if (!count($ids)) continue;
            $params = ['CustomerId=' . $customerId];
            foreach ($ids as $id) $params[] = 'ProductId=' . $id;
            $params[] = 'pageSize=' . count($ids);
            $url = $baseRoute . '/' . $route . '?' . join('&', $params);
            EclipseModule::log($url);
            $requests[] = ['url' => $url, 'method' => 'GET', 'data' => null];
            $keys[] = $key;
        }

        $header = ['Content-Type: application/json', 'SessionToken: ' . $this->_getEclipseToken()];
        $data = $this->_curlMulti($requests, $header);

        if (!$data) {
            // expired session token - refresh and retry once, same as _fetch
            $this->_refreshToken();
            $header = ['Content-Type: application/json', 'SessionToken: ' . $this->_getEclipseToken()];
            $data = $this->_curlMulti($requests, $header);
            if (!$data) {
                EclipseModule::log("FETCH ERROR - mass price/inventory");
                throw new \Exception("SERVER ERROR - could not fetch data from eclipse");
            }
        }

        foreach ($keys as $i => $key) {
            $out[$key] = $data[$i]->results ?? [];
        }

        return $out;
    }


    // ====== ORDERS ====== //

    /** 
     * @param   array   $params search params
     * @param   ?User   $user   [optional] will default to currently logged in user
     * @return  ?array
     */
    public function getOrders(array $params, $user = null): ?array
    {

        if (!$user) $user = $this->_authUser();
        $customerId = $user->customerAccount->one()->eclipse_id;

        $result = $this->_fetch('SalesOrders', [
            'query' => array(
                // 'CustomerId' => $customerId,
                // 'ConsiderUserAuthBranch' => 'true',
            ),
        ]);

        // need to parse order results before using this route

        return $result;
    }

    /** 
     * @param   array   $params     order details
     * @param   ?User   $user       [optional] will default to currently logged in user
     * @param   bool    $preview    [optional] submit as preview. Default is false.
     * @return  ?object
     */
    public function submitOrder(array $params, ?User $user = null, bool $preview = false): ?object
    {

        if (!$user) $user = $this->_authUser();

        $result = $this->_fetch($preview ? 'SalesOrders/Preview' : 'SalesOrders', [
            'data' => $params,
            'method' => 'POST'
        ]);

        if (!isset($result->results)) {
            EclipseModule::log("NO RESULTS FROM ORDER SUBMISSION:");
            EclipseModule::log(json_encode($params));
            EclipseModule::log('resulting data:');
            EclipseModule::log(json_encode($result));

            // throw error instead?

            if ($preview) {
                throw new \Exception(json_encode($result));
            }

            if (isset($result->errors) && count($result->errors)) {
                $errorMessages = join("\n", array_map( fn($err) => $err->message , $result->errors ));
                $message = "We encountered an error submitting your order:\n$errorMessages";
                EclipseModule::log($message);
                throw new \Exception($message);
            }

            throw new \Exception("We encountered an error submitting your order");
        }

        $orderData = $this->parseOrderResults($result->results);

        return $orderData[0];
    }

    /** 
     * @param   array   $params     order details
     * @param   ?User   $user       [optional] will default to currently logged in user
     * @return  ?object
     */
    public function previewOrder(array $params, ?User $user = null): ?object
    {
        return $this->submitOrder($params, $user, true);
    }

    /**
     * Parse order data into easily readable format
     * - set "isOpen" property on each line, based on openLineIds attribute on parent order
     * @param   object[]    $orderResults
     * @return  array
     */
    public function parseOrderResults(array $orderResults): array {

        $parsedResults = [];
        foreach ($orderResults as $order) {

            // parse open line IDs
            $openLines = $order->openLineIds ?? null;

            $openLineIds = (object)[];
            if ($openLines) {
                foreach ($openLines as $line) {
                    $openLineIds->{$line->lineId} = true;
                }
            }

            $order->lines = array_map(function($line) use ($openLineIds, $openLines) {
                if ($openLines) {
                    $line->isOpen = $openLineIds->{$line->lineId} ?? false;
                }

                if (!empty($line->generations)) {
                    $line->generations = array_map(function($gen) use ($line) {
                        $lineId = isset($line->lineId) ? (int)$line->lineId : null;
                        $gen->serialNumbers = self::parseSerialNumbersFromGeneration($gen, $lineId);
                        return $gen;
                    }, $line->generations);
                }

                return $line;
            }, $order->lines ?? []);

            // parse payments
            $payments = $order->payments ?? [];
            $paymentsByGeneration = [];
            foreach($payments as $payment) {
                $amount = $this->getArPaymentFromGlPostings($payment->glPostings);

                $paymentsByGeneration[$payment->generationId] = $payment->glDate;

                // Generation payments do not always line up.
                // add payments by amount so it can be cross-referenced later
                if ($amount) {
                    $paymentsByGeneration["amount:$amount"] = $payment->glDate;
                }

            }

            $order->paymentsByGeneration = (object)$paymentsByGeneration;


            $parsedResults[] = $order;
        }

        
        return $parsedResults;
    }

    /**
     * Extract serial number strings from a generation's Eclipse payload.
     *
     * @return string[]
     */
    public static function parseSerialNumbersFromGeneration(object $gen, ?int $lineId = null): array
    {
        $serials = [];

        foreach ((array)($gen->serialNumbers ?? []) as $entry) {
            if (is_string($entry)) {
                $serial = trim($entry);
                $entryLineId = null;
            } else {
                $data = (array)$entry;
                $serial = trim((string)($data['serialNumber'] ?? ''));
                $entryLineId = isset($data['lineId']) ? (int)$data['lineId'] : null;
            }

            if ($lineId !== null && $entryLineId !== null && $entryLineId !== $lineId) {
                continue;
            }

            if ($serial !== '') {
                $serials[] = $serial;
            }
        }

        return array_values(array_unique($serials));
    }

    /**
     * Search through a glPostings array for a posting with glAutopostCode of "AR", and return the value.
     * The postings array is found on a SalesOrder return from Eclipse, either on a generation, or on a payment in the payments array.
     * @param   object[]    $glPostings
     * @return  float|null
     */
    public function getArPaymentFromGlPostings(array $glPostings): ?float {
        $amount = null;

        foreach($glPostings as $posting) {
            if ("AR" == $posting->glAutopostCode ?? null) {
                $amount = $posting->glAmount?->value ?? null;
                break;
            }
        }

        return $amount;
    }

    // ====== ACCOUNT INQUIRY ====== //

    /** 
     * @param   object      $query  query parameters (\DateTime AsOfDate, string[] Br (branch), boolean ARInquiryDetails, integer PageNum)
     * @param   User|null       $user   [optional] Will default to currently logged in user
     * @return  object|null
     */
    public function getAccountInquiry(object $query, ?User $user = null): ?object
    {
        // set customerId from current user
        if (!$user) $user = $this->_authUser();
        $customerId = $user->customerAccount->one()->effectiveBillTo;

        // default query date
        if (empty($query->date)) $query->date = new DateTime();

        $data = $this->_fetch('ARInquiry', [
            'query' => array(
                'CustomerId' => $customerId,
                'AsOfDate' => $query->date->format(DateTime::ATOM),
                'ARInquiryDetails' => var_export(boolval($query->ARInquiryDetails ?? false), true),
                'PageNum' => $query->pageNum ?? 1,
                'Months' => $query->months ?? 6,
                'Currency' => 'USD',
            ),
        ]);

        if (!isset($data->results[0])) return null;

        return (object)$data->results[0];
    }



    public function formatBranchQtyResult($arr)
    {

        $branches = [];

        foreach ($arr as $branch) {
            preg_match('/(^\d+)/i', $branch->warehouse, $id);
            $qty = $branch->warehouseQty;
            $branches[$id[0]] = [
                'name' => str_replace($id[0] . " - ", "", $branch->warehouse),
                'qty' => $qty
            ];
        }

        return $branches;
    }

    /**
     * Send an email if we get an errant response from the eclipse api. Limit this to once per 3 hours
     * @param   string  $key    Enter an optional key to track specific instances of failure
     * @param   array   $data   Optional - send an array of data to send in the email notice
     */
    public function logEclipseApiFailure(string $key = 'default', array $data = []) {
        $cacheKey = "eclipse-api-failure-sent--$key";

        // if we already sent a message, do nothing
        if ( Craft::$app->cache->get($cacheKey) ) return;

        // Extract the base domain name from the site URL
        $siteUrl = UrlHelper::siteUrl();
        $baseDomain = parse_url($siteUrl, PHP_URL_HOST);


        // TODO - send email notice
        $message = new Message();

        $subject = "eclipse API failure";
        if ($key != 'default') $subject .= ": $key";

        $body = "Eclipse API did not return a valid response";
        if ($data) {
            $body .= "<br>";
            
            foreach($data as $key => $value) {
                if (is_iterable($value)) {
                    $value = json_encode($value);
                } elseif ($value instanceof DateTime) {
                    $value = $value->format('Y-m-d H:i:s');
                }
                $body .= "<br><strong>$key:</strong>&nbsp;" . $value;
            }
        }

        $message
            ->setTo('developers@edencreative.co')
            ->setFrom("noreply@$baseDomain")
            ->setSubject($subject)
            ->setHtmlBody($body)

            ->send();

        // three hour cache duration
        $duration = 60 * 60 * 3;
        Craft::$app->cache->set($cacheKey, true, $duration);
    }


    // Private Methods
    // =========================================================================

    private function _authUser(): User
    {
        $userSession = Craft::$app->getUser();
        $user = $userSession->getIdentity();
        return $user;
    }

    private function _login()
    {
        $url = $this::eclipseBaseApi() . '/Sessions';
        $username = App::env('ECLIPSE_USER');
        $password = App::env('ECLIPSE_PASSWORD');

        $data = json_encode(
            array(
                'username' => $username,
                'password' => $password,
            )
        );

        // use key 'http' even if you send the request to https://...
        $options = array(
            'http' => array(
                'method'  => 'POST',
                'header'  => 'Content-Type: application/json',
                'content' => $data,
            )
        );

        $context  = stream_context_create($options);

        $result = @file_get_contents($url, false, $context);

        // handle error
        if ($result === FALSE) return false;

        // store session token in db
        $this->_storeEclipseSession($username, json_decode($result));
        return json_decode($result);
    }

    private function _fetch($route, $config = [], $recursive = true): ?Object
    {
        // set base request route
        $baseRoute = $this::eclipseBaseApi();

        $url = $baseRoute . '/' . $route;

        // ======================================= //
        // ======== CREATE REQUEST OBJECT ======== //
        // ======================================= //

        // attach serialized query to url
        if ($config['query'] ?? null) {
            $params = array_map(function ($key) use ($config) {
                $val = $config['query'][$key];
                if (is_array($val)) {
                    return join("&", array_map(function ($v) use ($key) {
                        return $key . '=' . $v;
                    }, $val));
                } else {
                    return $key . '=' . $val;
                }
            }, array_keys($config['query']));
            $query = '?' . join("&", $params);
            $url .= $query;
        }

        EclipseModule::log($url);

        // set default header
        $header = $config['header'] ?? array('Content-Type: application/json');

        // log in to eclipse and attach session token
        $token = $this->_getEclipseToken();
        $header[] = "SessionToken: $token";

        $requests = [
            [
                'url' => $url,
                'method' => $config['method'] ?? 'GET',
                'data' => $config['data'] ?? null,
            ]
        ];

        $data = $this->_curlMulti($requests, $header);


        // ======================================= //
        // ========= Attempt Data Fetch ========== //
        // ======================================= //

        if (!$data) {
            // an error occurred
            // $error = error_get_last();

            if (
                // (
                //     str_contains($error['message'], '401 Unauthorized')
                //     || str_contains($error['message'], '419 Authentication')
                //     || str_contains($error['message'], 'Failed to open stream')
                // )
                $recursive
            ) {
                // Unauthorized (expired session token), and recursive (this was the initial request)
                $this->_refreshToken();
                // attempt the request again, without the recursive setting
                return $this->_fetch($route, $config, false);
            } else {
                // An error occurred refreshing the token, or re-trying the request (no longer recursive)
                EclipseModule::log("FETCH ERROR - " . $route);
                EclipseModule::log("config: " . json_encode($config));
                throw new \Exception("SERVER ERROR - could not fetch data from eclipse");
            }
        } else {
            // success - decode data and return
            return $data[0];
        }
    }

    private function _fetchMulti($route, array $configs = [], array $header = null, $recursive = true): ?array
    {
        $originalHeader = $header;

        // set base request route
        $url = $this::eclipseBaseApi() . '/' . $route;

        // ======================================= //
        // ======= CREATE REQUEST OBJECTS ======== //
        // ======================================= //

        $requests = array_map(function ($config) use ($url) {

            $urlWithQuery = $url;

            // attach serialized queries to url
            if ($config['query'] ?? null) {
                $params = array_map(function ($key) use ($config) {
                    return $key . '=' . $config['query'][$key];
                }, array_keys($config['query']));
                $query = '?' . join("&", $params);
                $urlWithQuery .= $query;
            }

            return [
                'url' => $urlWithQuery,
                'method' => $config['method'] ?? 'GET',
                'data' => $config['data'] ?? null,
            ];
        }, $configs);

        // set default header
        $header = $header ?? array('Content-Type: application/json');

        // log in to eclipse and attach session token
        $token = $this->_getEclipseToken();
        $header[] = "SessionToken: $token";


        $data = $this->_curlMulti($requests, $header);


        // ======================================= //
        // ========= Attempt Data Fetch ========== //
        // ======================================= //

        if (!$data) {
            // an error occurred
            // $error = error_get_last();

            if (
                // (
                //     str_contains($error['message'], '401 Unauthorized')
                //     || str_contains($error['message'], '419 Authentication')
                //     || str_contains($error['message'], 'Failed to open stream')
                // )
                $recursive
            ) {
                // Unauthorized (expired session token), and recursive (this was the initial request)
                $this->_refreshToken();
                // attempt the request again, without the recursive setting
                return $this->_fetchMulti($route, $configs, $originalHeader, false);
            } else {
                // An error occurred refreshing the token, or re-trying the request (no longer recursive)
                throw new \Exception("SERVER ERROR - could not fetch data from eclipse");
            }
        } else {
            // success - decode data and return
            return $data;
        }
    }

    private function _curlMulti(array $requests, array $headers): ?array
    {

        // Initialize the multi-cURL handle
        $multi_handle = curl_multi_init();

        // Set up the individual cURL handles
        $handles = [];
        foreach ($requests as $request) {
            $handle = curl_init($request['url']);
            curl_setopt($handle, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($handle, CURLOPT_RETURNTRANSFER, 1);

            if ($request['method'] == 'POST') {
                // Set the request method to POST
                curl_setopt($handle, CURLOPT_POST, true);
                // Set the POST data
                curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($request['data'] ?? []));
            }

            $handles[] = $handle;
        }

        // Add the handles to the multi-handle
        foreach ($handles as $handle) {
            curl_multi_add_handle($multi_handle, $handle);
        }

        // Execute the multi-handle
        $running = null;
        do {
            curl_multi_exec($multi_handle, $running);
            usleep(50000); // sleep for 0.05 seconds
        } while ($running);


        // Get the results from the handles
        $results = [];

        $failed = false;
        foreach ($handles as $handle) {
            // $results[] = (object)curl_multi_info_read($handle);

            $res = json_decode(curl_multi_getcontent($handle));
            if (!$res) $failed = true;

            $results[] = $res ?? null;
            curl_multi_remove_handle($multi_handle, $handle);
        }

        // Clean up
        curl_multi_close($multi_handle);

        // Return Data
        return $failed ? null : $results;
    }

    private function _refreshToken()
    {

        $session = $this->_getEclipseSession();
        if (!$session) return $this->_login();

        if (!$this->_sessionIsRefreshing($session)) {

            try {
                // Set "refreshing" date in database
                $this->_dbUpdateSession($session['id'], [
                    'refreshing' => (new \DateTime())->format('Y-m-d H:i:s')
                ]);

                if (!$session['refresh_token']) throw new \Exception("No refresh token available");

                // fetch eclipse refresh action
                $data = $this->_fetch('SessionRefresh', [
                    'method' => "POST",
                    'data' => [
                        'refreshToken' => $session['refresh_token']
                    ],
                    'header' => array()
                ], false);

                if ($data->sessionToken) {
                    // on success, store session token
                    $this->_dbUpdateSession($session['id'], [
                        'session_token' => $data->sessionToken,
                        'refresh_token' => $data->refreshToken ?? null,
                        'refreshing' => null,
                    ]);
                } else {
                    throw new \Exception("Failed to refresh session");
                }
            } catch (\Exception $e) {
                // on failure, login
                $this->_login(); //login will clear refreshing attribute
            }
        } else {
            // currently refreshing... wait
            while ($session && $this->_sessionIsRefreshing($session)) {
                usleep(100000); // wait 1/10 seconds
                $session = $this->_getEclipseSession();
            }
            return;
        }
    }

    private function _sessionIsRefreshing($session)
    {
        $refreshing = $session['refreshing'];
        $timeSinceRefreshing = $refreshing ? time() - strtotime($refreshing) : null; // time in seconds : cut off at 15s

        if ($refreshing && $timeSinceRefreshing < 15) {
            return true;
        }

        if ($timeSinceRefreshing >= 15) {
            EclipseModule::log("session token refresh timeout");
        }

        return false;
    }

    private function _getEclipseSession()
    {
        $session = (new Query())
            ->from('eclipse_session')
            ->where(['username' => App::env('ECLIPSE_USER')])
            ->one();

        return $session;
    }

    private function _getEclipseToken()
    {

        $session = $this->_getEclipseSession();

        // IF (token in database) return token
        if ($session && $session['session_token']) return $session['session_token'];

        // ELSE
        $res = $this->_login();
        $token = $res->sessionToken;
        return $token;
    }

    private function _storeEclipseSession($username, $data)
    {
        $session = (new Query())
            ->from('eclipse_session')
            ->where(['username' => App::env('ECLIPSE_USER')])
            ->one();

        if ($session) {
            // session for this username exists, update
            $this->_dbUpdateSession($session['id'], [
                'session_token' => $data->sessionToken,
                'refresh_token' => $data->refreshToken,
                'refreshing' => null,
            ]);
        } else {
            // create new session info for this username
            $this->_dbCreateSession($username, $data);
        }
    }

    private function _dbCreateSession($username, $data)
    {
        Craft::$app->db->createCommand()
            ->insert('{{%eclipse_session}}', [
                'username' => $username,
                'session_token' => $data->sessionToken,
                'refresh_token' => $data->refreshToken,
            ])
            ->execute();
    }

    private function _dbUpdateSession($id, $data)
    {
        Craft::$app->db->createCommand()
            ->update('{{%eclipse_session}}', $data, ['id' => $id])
            ->execute();
    }
}
