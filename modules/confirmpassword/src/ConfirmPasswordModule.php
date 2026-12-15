<?php
namespace modules\confirmpassword;

use Craft;
use yii\base\Module;
use yii\base\Event;
use craft\elements\User;

/**
 * Custom module class.
 *
 * This class will be available throughout the system via:
 * `Craft::$app->getModule('confirm-password')`.
 *
 * You can change its module ID ("confirm-password") to something else from
 * config/app.php.
 *
 * If you want the module to get loaded on every request, uncomment this line
 * in config/app.php:
 *
 *     'bootstrap' => ['confirm-password']
 */

class ConfirmPasswordModule extends Module
{

    // Public Methods
    // =========================================================================

    public function init(): void
    {
        // Call the `Module::init()` method, which will do its own initializations
        parent::init();
        
        // Define a custom alias using the module ID
        Craft::setAlias('@confirm-password', __DIR__);


        // Your custom code will go here

        // Event - User Saved
        Event::on(User::class, User::EVENT_BEFORE_SAVE, function(Event $event) {

            $request = Craft::$app->getRequest();
            // skip when running in console or control panel requests
            if ($request->getIsConsoleRequest() || $request->getIsCpRequest()) return;

            if (!$event->sender->newPassword) return;
            // if ($event->sender->admin) return;

            $formData = $request->post();

            $newPassword =  $formData['newPassword'] ?? null;
            $confirmPassword =  $formData['confirmPassword'] ?? null;

        
            if ($newPassword != $confirmPassword){
                $user = $event->sender;
                $user->addError('newPassword', 'Confirm password does not match new password');

                $event->isValid = false;
            }
        });
    }

    public function getName() { return 'Confirm Password'; }
    public function getVersion() { return '1.0.0'; }
    public function getDeveloper() { return 'Trevor - EdenCreative'; }
    public function getDeveloperUrl() { return 'https://edencreative.co'; }
}