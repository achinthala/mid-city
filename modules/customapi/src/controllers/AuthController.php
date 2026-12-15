<?php

namespace modules\customapi\controllers;

use Craft;
use craft\web\Response;
use craft\web\Controller;
use craft\elements\User;
use craft\helpers\User as UserHelper;
use craft\events\LoginFailureEvent;
use modules\customeraccounts\services\AccountsService as CustomerAccountService;
use modules\midcitycommerce\models\Cart;

class AuthController extends Controller
{

    // Properties
    // =========================================================================


    /**
     * @event LoginFailureEvent The event that is triggered when a failed login attempt was made
     */
    const EVENT_LOGIN_FAILURE = 'loginFailure';

    protected array|bool|int $allowAnonymous = ['login', 'logout'];



    /**
     * Displays the login template, and handles login post requests.
     *
     * @return Response|null
     * @throws BadRequestHttpException
     */
    public function actionLogin(): Response
    {
        $userSession = Craft::$app->getUser();
        if (!$userSession->getIsGuest()) {
            // Too easy.
            return $this->_handleSuccessfulLogin();
        }

        $loginName = $this->request->getRequiredBodyParam('loginName');
        $password = $this->request->getRequiredBodyParam('password');
        $rememberMe = (bool)$this->request->getBodyParam('rememberMe');

        // Does a user exist with that username/email?
        $user = Craft::$app->getUsers()->getUserByUsernameOrEmail($loginName);

        if (!$user || $user->password === null) {
            // Delay again to match $user->authenticate()'s delay
            Craft::$app->getSecurity()->validatePassword('p@ss1w0rd', '$2y$13$nj9aiBeb7RfEfYP3Cum6Revyu14QelGGxwcnFUKXIrQUitSodEPRi');
            return $this->_handleLoginFailure(User::AUTH_INVALID_CREDENTIALS);
        }

        // Did they submit a valid password, and is the user capable of being logged-in?
        if (!$user->authenticate($password)) {
            return $this->_handleLoginFailure($user->authError, $user);
        }

        // Get the session duration
        $generalConfig = Craft::$app->getConfig()->getGeneral();
        if ($rememberMe && $generalConfig->rememberedUserSessionDuration !== 0) {
            $duration = $generalConfig->rememberedUserSessionDuration;
        } else {
            $duration = $generalConfig->userSessionDuration;
        }

        // Try logging them in
        if (!$userSession->login($user, $duration)) {
            // Unknown error
            return $this->_handleLoginFailure(null, $user);
        }

        return $this->_handleSuccessfulLogin();
    }



    /**
     * Displays the login template, and handles login post requests.
     *
     * @return Response|null
     * @throws BadRequestHttpException
     */
    public function actionLogout(): Response
    {
        
        // Passing false here for reasons.
        Craft::$app->getUser()->logout(false);

        $return = [
            'success' => true,
        ];

        if (Craft::$app->getConfig()->getGeneral()->enableCsrfProtection) {
            $return['csrfTokenValue'] = $this->request->getCsrfToken();
        }

        return $this->asJson($return);
    }


    /**
     * Redirects the user after a successful login attempt, or if they visited the Login page while they were already
     * logged in.
     *
     * @return Response
     */
    private function _handleSuccessfulLogin(): Response
    {
        $cas = new CustomerAccountService();

        // get auth user
        $userSession = Craft::$app->getUser();
        $authUser = $userSession->getIdentity();

        // get selected store information
        $store = $cas->myStore;
        $storeId = $cas->myStoreId;
        $storeLabel = $cas->myStoreLabel;
        $storeManager = $cas->myStoreManager;

        // get cart information
        $cart = new Cart();

        // NOTE: All data under 'user' should be mimicked in the _partials/vue-props/sign-in.twig template
        $return = [
            'success' => true,
            'user' => [
                'username' => $authUser->username,
                'fullName' => $authUser->fullName,
                'permission_tags' => $cas->myCustomerAccount?->permissionTags->ids(),
                'my_store_id' => $storeId,
                'my_store_label' => $storeLabel,
                'my_store_manager' => $storeManager,
                'is_admin' => !!$authUser->admin,
                // 'email' => $authUser->email,
                // 'displayName' => $authUser->username ?? $authUser->email,
                'product_access' => $cas->myCustomerAccount?->restrictProductAccess ? 'restricted' : 'full',
                'product_restrictions' => $cas->buyLineRestrictions,
            ],
            'store' => $store ? [
                'id' => $store->id,
                'warehouse_id' => $store->warehouseId,
                'name' => $store->title,
                'label' => $storeLabel,
                'directions' => "https://www.google.com/maps/dir/?api=1&destination=" . $store->address->multiline(1)
            ] : null,
            'cart' => [
                'total' => $cart->itemCount,
            ],
        ];

        if (Craft::$app->getConfig()->getGeneral()->enableCsrfProtection) {
            $return['csrfTokenValue'] = $this->request->getCsrfToken();
        }

        Craft::$app->getResponse()->getHeaders()->set('Access-Control-Allow-Origin', '*');
        Craft::$app->getResponse()->setStatusCode(200);
        return $this->asJson($return);
    }

    /**
     * Handles a failed login attempt.
     *
     * @param string|null $authError
     * @param User|null $user
     * @return Response|null
     * @throws ServiceUnavailableHttpException
     */
    private function _handleLoginFailure(string $authError = null, User $user = null)
    {
        // Delay randomly between 0 and 1.5 seconds.
        usleep(random_int(0, 1500000));

        $message = UserHelper::getLoginFailureMessage($authError, $user);

        // Fire a 'loginFailure' event
        $event = new LoginFailureEvent([
            'authError' => $authError,
            'message' => $message,
            'user' => $user,
        ]);
        $this->trigger(self::EVENT_LOGIN_FAILURE, $event);

        Craft::$app->getResponse()->getHeaders()->set('Access-Control-Allow-Origin', '*');
        Craft::$app->getResponse()->setStatusCode(401);
        return $this->asJson([
            'errorCode' => $authError,
            'error' => $event->message,
        ]);
    }
    
}
