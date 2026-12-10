<?php namespace RainLab\User\Controllers\Users;

use Db;
use Url;
use Auth;
use Site;
use Lang;
use Flash;
use Response;
use RainLab\User\Models\UserGroup;
use RainLab\User\Models\UserLog;

/**
 * HasEditActions
 */
trait HasEditActions
{
    /**
     * Manually activate a user
     */
    public function preview_onActivate($recordId = null)
    {
        $model = $this->formFindModelObject($recordId);

        $model->markEmailAsVerified();

        Flash::success(__("User has been activated"));

        if ($redirect = $this->makeRedirect('update-close', $model)) {
            return $redirect;
        }
    }

    /**
     * preview_onBan manually bans a user
     */
    public function preview_onBanUser($recordId = null)
    {
        $model = $this->formFindModelObject($recordId);

        $model->ban();

        UserLog::createSystemRecord($model->getKey(), UserLog::TYPE_ADMIN_BAN);

        Flash::success(__("User has been banned"));

        if ($redirect = $this->makeRedirect('update-close', $model)) {
            return $redirect;
        }
    }

    /**
     * preview_onUnban manually unbans a user
     */
    public function preview_onUnbanUser($recordId = null)
    {
        $model = $this->formFindModelObject($recordId);

        $model->unban();

        UserLog::createSystemRecord($model->getKey(), UserLog::TYPE_ADMIN_UNBAN);

        Flash::success(__("User has been unbanned"));

        if ($redirect = $this->makeRedirect('update-close', $model)) {
            return $redirect;
        }
    }

    /**
     * preview_onApproveUser manually approves a user awaiting activation
     */
    public function preview_onApproveUser($recordId = null)
    {
        $model = $this->formFindModelObject($recordId);

        $model->approve();

        UserLog::createSystemRecord($model->getKey(), UserLog::TYPE_ADMIN_APPROVE);

        Flash::success(__("User has been approved"));

        if ($redirect = $this->makeRedirect('update-close', $model)) {
            return $redirect;
        }
    }

    /**
     * preview_onAnonymizeUser removes a user's personal details but keeps the account
     */
    public function preview_onAnonymizeUser($recordId = null)
    {
        $model = $this->formFindModelObject($recordId);

        Db::transaction(function() use ($model) {
            $model->anonymize();

            UserLog::createSystemRecord($model->getKey(), UserLog::TYPE_ADMIN_ANONYMIZE);
        });

        Flash::success(__("User has been anonymized"));

        if ($redirect = $this->makeRedirect('update-close', $model)) {
            return $redirect;
        }
    }

    /**
     * Display the convert to registered user popup
     */
    public function preview_onLoadConvertGuestForm($recordId)
    {
        $this->vars['groups'] = UserGroup::withoutGuest()->get();

        return $this->makePartial('convert_guest_form');
    }

    /**
     * Manually convert a guest user to a registered one
     */
    public function preview_onConvertGuest($recordId)
    {
        $model = $this->formFindModelObject($recordId);

        // Convert user and send notification
        $model->convertToRegistered(post('send_registration_notification', false));

        // Add user to new group, or remove from guest group
        if (($groupId = post('new_group')) && ($group = UserGroup::find($groupId))) {
            $model->primary_group = $group;
            $model->save();
        }

        UserLog::createSystemRecord($model->getKey(), UserLog::TYPE_ADMIN_CONVERT_GUEST);

        Flash::success(__("User has been converted to a registered account"));

        if ($redirect = $this->makeRedirect('update-close', $model)) {
            return $redirect;
        }
    }

    /**
     * Impersonate this user
     */
    public function preview_onImpersonateUser($recordId)
    {
        if (!$this->user->hasAccess('rainlab.users.impersonate_user')) {
            return Response::make(Lang::get('backend::lang.page.access_denied.label'), 403);
        }

        $model = $this->formFindModelObject($recordId);

        Auth::impersonate($model);

        UserLog::createSystemRecord($model->getKey(), UserLog::TYPE_ADMIN_IMPERSONATE);

        Flash::success(__("You are now impersonating this user"));

        // Open a new window to impersonate the user
        $baseUrl = Site::hasMultiEditSite()
            ? Site::getEditSite()->base_url
            : Url::to('/');

        return [
            'baseUrl' => $baseUrl
        ];
    }

    /**
     * preview_onRestoreUser restores a user
     */
    public function preview_onRestoreUser($recordId = null)
    {
        $model = $this->formFindModelObject($recordId);

        $model->restore();

        UserLog::createSystemRecord($model->getKey(), UserLog::TYPE_ADMIN_RESTORE);

        Flash::success(__("Restored the selected users"));

        if ($redirect = $this->makeRedirect('delete', $model)) {
            return $redirect;
        }
    }

    /**
     * update_onDelete
     */
    public function update_onDelete($recordId = null)
    {
        return $this->preview_onDelete($recordId);
    }

    /**
     * update_onDelete force deletes a user.
     */
    public function preview_onDelete($recordId = null)
    {
        $model = $this->formFindModelObject($recordId);

        Db::transaction(function() use ($model) {
            UserLog::createSystemRecord($model->getKey(), UserLog::TYPE_ADMIN_DELETE);

            $model->smartDelete();
        });

        Flash::success(__("Deleted the selected users"));

        if ($redirect = $this->makeRedirect('delete', $model)) {
            return $redirect;
        }
    }
}
