<?php namespace RainLab\User\Models;

use Str;
use Event;
use Model;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\CanResetPassword;
use October\Rain\Auth\AuthException;

/**
 * User record
 *
 * @property int $id
 * @property bool $is_guest
 * @property bool $is_mail_blocked
 * @property string $first_name
 * @property string $last_name
 * @property string $username
 * @property string $email
 * @property string $company
 * @property string $phone
 * @property string $city
 * @property string $zip
 * @property int $state_id
 * @property int $country_id
 * @property string $notes
 * @property string $password
 * @property string $remember_token
 * @property string $two_factor_secret
 * @property string $two_factor_recovery_codes
 * @property bool $is_approved
 * @property int $primary_group_id
 * @property string $created_ip_address
 * @property string $last_ip_address
 * @property string $banned_reason
 * @property \Illuminate\Support\Carbon $banned_at
 * @property \Illuminate\Support\Carbon $activated_at
 * @property \Illuminate\Support\Carbon $two_factor_confirmed_at
 * @property \Illuminate\Support\Carbon $anonymized_at
 * @property \Illuminate\Support\Carbon $deleted_at
 * @property \Illuminate\Support\Carbon $updated_at
 * @property \Illuminate\Support\Carbon $created_at
 *
 * @package rainlab\user
 * @author Alexey Bobkov, Samuel Georges
 */
class User extends Model implements Authenticatable, CanResetPassword
{
    use \RainLab\User\Models\User\HasTwoFactor;
    use \RainLab\User\Models\User\HasPersistCode;
    use \RainLab\User\Models\User\HasPasswordReset;
    use \RainLab\User\Models\User\HasAnonymization;
    use \RainLab\User\Models\User\HasAuthenticatable;
    use \RainLab\User\Models\User\HasEmailVerification;
    use \RainLab\User\Models\User\HasModelAttributes;
    use \RainLab\User\Models\User\HasModelScopes;
    use \October\Rain\Database\Traits\SoftDelete;
    use \October\Rain\Database\Traits\Validation;
    use \October\Rain\Database\Traits\Encryptable;
    use \October\Rain\Database\Traits\Purgeable;
    use \October\Rain\Database\Traits\Hashable;

    /**
     * @var string table associated with the model
     */
    protected $table = 'users';

    /**
     * @var array rules
     */
    public $rules = [
        'first_name' => ['required', 'string', 'max:255'],
        'email' => ['required', 'between:3,255', 'email', 'unique:users,email,NULL,id,is_guest,!1'],
        'username' => ['required', 'between:2,255', 'unique:users,username,NULL,id,is_guest,!1'],
        'password' => ['required:create', 'string', 'confirmed'],
        'avatar' => ['nullable', 'image', 'max:4000'],
    ];

    /**
     * @var array dates
     */
    protected $dates = [
        'last_seen',
        'banned_at',
        'deleted_at',
        'created_at',
        'updated_at',
        'activated_at',
        'anonymized_at',
        'two_factor_confirmed_at',
    ];

    /**
     * casts for the model attributes
     */
    protected function casts()
    {
        return [
            'is_approved' => 'boolean',
        ];
    }

    /**
     * @var array fillable attributes
     */
    protected $fillable = [
        'first_name',
        'last_name',
        'username',
        'email',
        'password',
        'password_confirmation',
        'is_guest',
    ];

    /**
     * hidden attributes
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret'
    ];

    /**
     * @var array purgeable attribute names which should not be saved to the database.
     */
    protected $purgeable = [
        'password_confirmation',
        'send_invite'
    ];

    /**
     * @var array hashable list of attribute names which should be hashed using the Bcrypt hashing algorithm
     */
    protected $hashable = [
        'password'
    ];

    /**
     * @var array encryptable is a list of attribute names which should be encrypted
     */
    protected $encryptable = [
        'two_factor_secret',
        'two_factor_recovery_codes'
    ];

    /**
     * appends accessors to the model's array form.
     */
    protected $appends = [
        'avatar_url'
    ];

    /**
     * @var array belongsToMany
     */
    public $belongsToMany = [
        'groups' => [
            UserGroup::class,
            'table' => 'users_groups'
        ]
    ];

    /**
     * @var array hasMany relations
     */
    public $hasMany = [
        'activity_log' => [UserLog::class, 'delete' => true],
    ];

    /**
     * @var array belongsTo
     */
    public $belongsTo = [
        'primary_group' => UserGroup::class
    ];

    /**
     * @var array attachOne
     */
    public $attachOne = [
        'avatar' => \System\Models\File::class
    ];

    /**
     * @var string|null loginAttribute
     */
    public static $loginAttribute = null;

    /**
     * Converts a guest user to a registered one and sends an invitation notification.
     * @return void
     */
    public function convertToRegistered($sendNotification = true)
    {
        // Already a registered user
        if (!$this->is_guest) {
            return;
        }

        $this->primary_group = UserGroup::getRegisteredGroup();
        $this->is_guest = false;
        $this->save();

        if ($sendNotification) {
            $this->sendConfirmRegistrationNotification();
        }
    }

    /**
     * Returns the public image file path to this user's avatar.
     */
    public function getAvatarThumb($size = 64, $options = null)
    {
        if (is_string($options)) {
            $options = ['default' => $options];
        }
        elseif (!is_array($options)) {
            $options = [];
        }

        // Default is "mm" (Mystery man)
        $default = array_get($options, 'default', 'mm');

        if ($this->avatar) {
            return $this->avatar->getThumb($size, $size, $options);
        }
        else {
            $emailHash = md5(strtolower(trim($this->email)));
            $defaultUrl = urlencode($default);
            return "//www.gravatar.com/avatar/{$emailHash}?s={$size}&d={$defaultUrl}";
        }
    }

    /**
     * Get the name of the password attribute for authentication.
     */
    public function getAuthPasswordName(): string
    {
        return 'password';
    }


    //
    // Merging
    //

    /**
     * mergeUser absorbs another user's owned records into this user,
     * then deletes the merged user. This user is the "leading" user
     * and keeps all its own attributes.
     */
    public function mergeUser(User $mergedUser)
    {
        if ($this->getKey() === $mergedUser->getKey()) {
            throw new \ApplicationException("Cannot merge a user with itself.");
        }

        /**
         * @event rainlab.user.mergeUser
         * Called when a user is being merged into another. Plugins should
         * reassign any records owned by $mergedUser to $this (the leading user).
         *
         * Example usage:
         *
         *     Event::listen('rainlab.user.mergeUser', function($leadingUser, $mergedUser) {
         *         Order::where('user_id', $mergedUser->id)
         *             ->update(['user_id' => $leadingUser->id]);
         *     });
         */
        Event::fire('rainlab.user.mergeUser', [$this, $mergedUser]);

        // Reassign core relations
        UserLog::where('user_id', $mergedUser->getKey())
            ->update(['user_id' => $this->getKey()]);

        // Log the merge
        UserLog::createSystemRecord($this->getKey(), UserLog::TYPE_ADMIN_MERGE, [
            'user_full_name' => $this->full_name,
            'merged_user_email' => $mergedUser->email,
            'merged_user_id' => $mergedUser->getKey(),
        ]);

        // Delete the merged user (force delete, no soft delete)
        $mergedUser->forceDelete();
    }

    //
    // Events
    //

    /**
     * smartDelete will only delete a user if the user.canDeleteUser event
     * allows it to happen.
     */
    public function smartDelete()
    {
        /**
         * @event user.canDeleteUser
         * Triggered before a user is deleted. This event should return true if the
         * user has dependencies and should be soft deleted to retain those relationships
         * and allow the user to be restored. Otherwise, it will be deleted forever.
         *
         * Example usage:
         *
         *     Event::listen('rainlab.user.canDeleteUser', function($user) {
         *         if ($user->orders->count()) {
         *             return true;
         *         }
         *     });
         *
         */
        if (
            Setting::get('soft_delete') ||
            Event::fire('rainlab.user.canDeleteUser', [$this], true) === false
        ) {
            return $this->delete();
        }

        return $this->forceDelete();
    }

    /**
     * beforeValidate event
     */
    public function beforeValidate()
    {
        // Apply rules Setting
        $this->addValidationRule('password', Setting::makePasswordRule());

        // Guests are special
        if ($this->is_guest) {
            $this->removeValidationRule('email', 'unique');
        }

        if ($this->is_guest && !$this->password) {
            // @deprecated replace with interface below (3.6.23)
            // $this->removeValidationRule('password');
            unset($this->rules['password']);
            $this->generatePassword();
        }

        // Confirmation would be an empty string if provided by a form
        if ($this->password && $this->password_confirmation === null) {
            $this->password_confirmation = $this->getOriginalHashValue('password');
        }

        // When the username is not used, the email is substituted.
        if ($this->shouldRegenerateUsername()) {
            $this->username = $this->email;
        }
    }

    /**
     * beforeCreate event
     */
    public function beforeCreate()
    {
        if ($this->is_guest) {
            $this->primary_group = UserGroup::getGuestGroup();
        }
        elseif (!$this->primary_group_id && !array_key_exists('primary_group_id', $this->attributes)) {
            $this->primary_group = UserGroup::getRegisteredGroup();
        }
    }

    /**
     * afterCreate event
     */
    public function afterCreate()
    {
        $this->restorePurgedValues();

        if ($this->send_invite) {
            $this->sendConfirmRegistrationNotification();
        }
    }

    /**
     * afterSave event mirrors the primary group into the secondary groups pivot
     */
    public function afterSave()
    {
        if ($this->primary_group_id) {
            $this->groups()->syncWithoutDetaching([$this->primary_group_id]);
            $this->unsetRelation('groups');
        }
    }

    /**
     * afterDelete event
     */
    public function afterDelete()
    {
        if ($this->isSoftDelete()) {
            Event::fire('rainlab.user.deactivate', [$this]);
        }
    }

    //
    // Banning
    //

    /**
     * ban this user, preventing them from signing in.
     */
    public function ban($reason = null)
    {
        if (!$this->is_banned) {
            $this->banned_reason = $reason;
            $this->banned_at = $this->freshTimestamp();
            $this->save(['force' => true]);
        }
    }

    /**
     * unban removes the ban on this user.
     */
    public function unban()
    {
        if ($this->is_banned) {
            $this->banned_reason = null;
            $this->banned_at = null;
            $this->save(['force' => true]);
        }
    }

    //
    // Approval
    //

    /**
     * approve marks the user as approved by an administrator.
     */
    public function approve()
    {
        if ($this->is_approved !== true) {
            $this->is_approved = true;
            $this->save(['force' => true]);
        }
    }

    /**
     * unapprove removes administrator approval from the user.
     */
    public function unapprove()
    {
        if ($this->is_approved !== false) {
            $this->is_approved = false;
            $this->save(['force' => true]);
        }
    }

    /**
     * isPendingApproval returns true when the user is explicitly unapproved and
     * awaiting an administrator, since an unhydrated model may not include the
     * approved-by-default attribute value.
     */
    public function isPendingApproval(): bool
    {
        $isApproved = $this->is_approved;

        return $isApproved !== null && (bool) $isApproved === false;
    }

    //
    // Last Seen
    //

    /**
     * touchIpAddress records the last_ip_address to reflect the last known IP for this user.
     */
    public function touchIpAddress(?string $ipAddress)
    {
        $this
            ->newQuery()
            ->where('id', $this->id)
            ->update(['last_ip_address' => $ipAddress])
        ;
    }

    /**
     * touchLastSeen checks if the user has been seen in the last 5 minutes, and if not,
     * updates the last_seen timestamp to reflect their online status.
     */
    public function touchLastSeen()
    {
        if ($this->isOnline()) {
            return;
        }

        $oldTimestamps = $this->timestamps;
        $this->timestamps = false;

        $this
            ->newQuery()
            ->where('id', $this->id)
            ->update(['last_seen' => $this->freshTimestamp()])
        ;

        $this->last_seen = $this->freshTimestamp();
        $this->timestamps = $oldTimestamps;

        /**
         * @event rainlab.user.seen
         * Fired when a user's last_seen timestamp transitions to online after inactivity.
         *
         * Example usage:
         *
         *     Event::listen('rainlab.user.seen', function ($user) {
         *         // Record the user presence event
         *     });
         *
         */
        Event::fire('rainlab.user.seen', [$this]);
    }

    /**
     * isOnline returns true if the user has been active within the last 5 minutes.
     */
    public function isOnline(): bool
    {
        if (!$this->last_seen) {
            return false;
        }

        return $this->last_seen > $this->freshTimestamp()->subMinutes(5);
    }

    /**
     * getLastSeen returns the date this user was last seen.
     * @deprecated use last_seen attribute
     * @return Carbon\Carbon
     */
    public function getLastSeen()
    {
        return $this->last_seen ?: $this->created_at;
    }

    //
    // Utils
    //

    /**
     * getNotificationVars returns the variables available when sending a user notification.
     */
    public function getNotificationVars(): array
    {
        $vars = [
            'full_name' => $this->full_name,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'login' => $this->login,
            'email' => $this->email,
            'username' => $this->username,
        ];

        // Extensibility
        $result = Event::fire('rainlab.user.getNotificationVars', [$this]);
        if ($result && is_array($result)) {
            $vars = call_user_func_array('array_merge', array_filter($result)) + $vars;
        }

        return $vars;
    }

    /**
     * generatePassword assigns this user with a random password.
     */
    public function generatePassword()
    {
        $this->password = $this->password_confirmation = Str::random(12).rand(10, 99);
    }

    /**
     * getPreference for this user
     */
    public function getPreference($item, $default = null)
    {
        if ($userId = $this->getKey()) {
            return UserPreference::getPreference($userId, $item, $default);
        }

        return $default;
    }

    /**
     * addGroup adds the user to the given group
     * @param Group|string $group
     */
    public function addGroup($group)
    {
        if (is_string($group)) {
            $group = UserGroup::findByCode($group);
        }

        if (!$group) {
            return;
        }

        if (!$this->inGroup($group, false)) {
            $this->groups()->attach($group);
            $this->unsetRelation('groups');
        }
    }

    /**
     * removeGroup removes the user from the given group
     * @param Group|string $group
     */
    public function removeGroup($group)
    {
        if (is_string($group)) {
            $group = UserGroup::findByCode($group);
        }

        if (!$group) {
            return;
        }

        if ($this->inGroup($group, false)) {
            $this->groups()->detach($group);
            $this->unsetRelation('groups');
        }
    }

    /**
     * inGroup see if the user is in the given group, including checking
     * if they are in the primary group
     * @param Group|string $group
     */
    public function inGroup($group, $inPrimary = true): bool
    {
        if (is_string($group)) {
            $group = UserGroup::findByCode($group);
        }

        if (!$group) {
            return false;
        }

        if ($inPrimary && $this->primary_group_id == $group->getKey()) {
            return true;
        }

        foreach ($this->groups as $inGroup) {
            if ($inGroup->getKey() == $group->getKey()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @deprecated use sendConfirmRegistrationNotification
     */
    protected function sendInvitation()
    {
        $this->sendConfirmRegistrationNotification();
    }

    /**
     * shouldRegenerateUsername checks if the username should be reset to the email address
     * this happens when the username field is not used but is required for logging in
     */
    protected function shouldRegenerateUsername(): bool
    {
        // There is no email source to use
        // Return false to fail validation and/or avoid data loss
        if (!$this->email) {
            return false;
        }

        // Safe: The username is empty
        if (!$this->username) {
            return true;
        }

        // Safe: Email has changed and was previously used as username
        return $this->isDirty('email') && (string) $this->getOriginal('email') === (string) $this->username;
    }
}
