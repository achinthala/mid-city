<?php

namespace modules\midcitycommerce\services;

use Craft;
use craft\elements\db\ElementQuery;
use craft\elements\db\ElementQueryInterface;
use craft\helpers\App;
use flipbox\saml\core\records\AbstractProvider;
use flipbox\saml\core\helpers\UrlHelper as SamlUrlHelper;
use flipbox\saml\idp\Saml as SamlIdp;
use yii\base\Component;
use craft\elements\User;
use modules\midcitycommerce\CommerceModule;
use modules\midcitycommerce\elements\ProductPermissionTag;
use modules\midcitycommerce\models\Cart;

class TwigService extends Component
{
    // Public Methods
    // =========================================================================

    /**
     * Load the cart for a particular user
     * @param   ?User   $user   optional - defaults to current user
     * @return  Cart
     */
    public function getCart(?User $user = null): Cart {
        return new Cart($user);
    }

    /**
     * Log a message to the mid-city custom log files
     * @param   string  $message
     * @param   ?string $extension  optional extension to specify alternate log files
     */
    public function log(string $message, ?string $extension = null) {
        CommerceModule::log($message, $extension);
    }

    /**
     * Returns a new element query for Product Permission Tags
     * @param   ?array   $criteria
     * @return  ElementQuery
     */
    public function getPermissionTags(?array $criteria = null): ElementQuery {
        $query = ProductPermissionTag::find();
        if ($criteria !== null) {
            Craft::configure($query, $criteria);
        }
        return $query;
    }

    /**
     * Suppli IdP-initiated SSO link when saml-idp is configured and the user
     * passes the SP Sync Groups / Access Control allow list (not View Account Inquiry).
     *
     * @param string $spEntityId
     * @param User|null $user
     * @return array{enabled: bool, url: string}
     */
    public function getSuppliSso(?string $spEntityId = null, ?User $user = null): array
    {
        $disabled = ['enabled' => false, 'url' => ''];
        $spEntityId = $spEntityId ?: (App::env('SUPPLI_SP_ENTITY_ID') ?: 'suppli-stg');

        $user ??= Craft::$app->getUser()->getIdentity();
        if (!$user) {
            return $disabled;
        }

        // Keep Suppli SSO group membership in sync for customers; button visibility
        // itself is decided only by SP Access Control below.
        $sync = CommerceModule::getInstance()->suppliSsoSync;
        if ($sync) {
            $sync->syncUser($user);
        }

        if (!Craft::$app->plugins->isPluginInstalled('saml-idp')
            || !Craft::$app->plugins->isPluginEnabled('saml-idp')
        ) {
            return $disabled;
        }

        /** @var SamlIdp|null $plugin */
        $plugin = Craft::$app->plugins->getPlugin('saml-idp');
        if (!$plugin) {
            return $disabled;
        }

        $serviceProvider = $plugin->getProvider()->findBySp([
            'entityId' => $spEntityId,
        ])->one();

        if (!$serviceProvider) {
            return $disabled;
        }

        if (!$this->userCanAccessSamlServiceProvider($user, $serviceProvider)) {
            return $disabled;
        }

        try {
            $url = SamlUrlHelper::buildEndpointUrl(
                $plugin->getSettings(),
                SamlUrlHelper::LOGIN_REQUEST_ENDPOINT,
                $serviceProvider,
                true,
            );
        } catch (\Throwable) {
            return $disabled;
        }

        if ($url === '') {
            return $disabled;
        }

        return [
            'enabled' => true,
            'url' => $url,
        ];
    }

    /**
     * Same access rules as flipbox SAML IdP when sending a SAML Response.
     *
     * @param User $user
     * @param AbstractProvider $serviceProvider
     * @return bool
     */
    private function userCanAccessSamlServiceProvider(User $user, AbstractProvider $serviceProvider): bool
    {
        $options = $serviceProvider->getGroupOptions();

        if ($options->shouldAllowAny()) {
            return true;
        }

        if ($options->shouldAllowNoGroupAssigned($user)) {
            return true;
        }

        foreach ($user->getGroups() as $group) {
            if ($options->shouldAllow($group->id)) {
                return true;
            }
        }

        return false;
    }
}
