<?php

namespace modules\customapi\services;

use Craft;
use yii\base\Component;
use craft\web\Request;
use craft\elements\User;


class UserService extends Component
{

    /**
     * @param Request   $request    the web request object
     * @param ?User     $user       [optional] - The user to update (defaults to current user)
     * @return object               property bool success, and either user or errors depending on result
     */
    public function updateUser(Request $request, ?User $user = null): object {
        if (!$user) $user = $this->_authUser();

        $stdParams = ['fullName', 'email', 'username'];
        $basicInfoParams = ['companyName', 'fax', 'jobTitle', 'phone'];

        // update standard params
        foreach ($stdParams as $field) {
            $val = $request->getBodyParam($field);

            if (!is_null($val)) {
                $user->{$field} = $val;
            }
        }

        // update entry block 'userBasicInformation'
        $basicInfoBlock = $user->userBasicInformation->one();
        foreach ($basicInfoParams as $field) {
            $val = $request->getBodyParam($field);

            if (!is_null($val)) {
                $basicInfoBlock->setFieldValue($field, $val);
            }
        }

        // save user
        $res = Craft::$app->elements->saveElement($user);
        $savedBasicInfo = Craft::$app->elements->saveElement($basicInfoBlock);

        if ($res && $savedBasicInfo) {
            return (object)[
                'success' => true,
            ];
        } else {
            return (object)[
                'success' => false,
                'errors' => $user->getErrors()
            ];
        } 
    }

    // === Private Methods === //
    /**
     * @return User get the currently logged in user
     */
    private function _authUser():User {
        $userSession = Craft::$app->getUser();
        $user = $userSession->getIdentity();
        return $user;
    }
}