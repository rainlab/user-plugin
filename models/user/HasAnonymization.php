<?php namespace RainLab\User\Models\User;

use Db;
use Str;
use Event;
use RainLab\User\Models\UserLog;
use ApplicationException;

/**
 * HasAnonymization removes a user's personal details but keeps the account, for users
 * whose records must be kept, eg: orders and invoices
 *
 * @package rainlab\user
 * @author Alexey Bobkov, Samuel Georges
 */
trait HasAnonymization
{
    /**
     * @var array anonymizable attributes are cleared when the user is anonymized. The
     * email, password, two-factor, IP addresses and avatar are always removed.
     */
    public $anonymizable = [
        'first_name',
        'last_name',
        'notes',
    ];

    /**
     * anonymize removes the user's personal details, signs them out everywhere and blocks
     * their mail, while the account and its records are kept
     */
    public function anonymize()
    {
        if ($this->isAnonymized()) {
            throw new ApplicationException(__("This user has already been anonymized."));
        }

        /**
         * @event rainlab.user.anonymizeUser
         * Called before a user's personal details are removed, so the user still has
         * their email address. Plugins should remove any personal details they store.
         * Attributes changed on the user are saved with the anonymized details.
         *
         * Example usage:
         *
         *     Event::listen('rainlab.user.anonymizeUser', function($user) {
         *         Subscriber::where('email', $user->email)->delete();
         *     });
         */
        Event::fire('rainlab.user.anonymizeUser', [$this]);

        $this->anonymizeActivityLog();

        foreach ($this->anonymizable as $attribute) {
            $this->{$attribute} = null;
        }

        // The .invalid domain is reserved, mail sent to it is never delivered
        $this->email = $this->username = 'user-'.$this->getKey().'@deleted.invalid';
        $this->password = Str::random(64);
        $this->setPersistCode($this->generatePersistCode());
        $this->remember_token = null;
        $this->activation_code = null;
        $this->two_factor_secret = null;
        $this->two_factor_recovery_codes = null;
        $this->two_factor_confirmed_at = null;
        $this->created_ip_address = null;
        $this->last_ip_address = null;
        $this->is_mail_blocked = true;
        $this->anonymized_at = $this->freshTimestamp();
        $this->forceSave();

        $this->avatar?->delete();
    }

    /**
     * isAnonymized returns true if the user's personal details were removed
     */
    public function isAnonymized(): bool
    {
        return (bool) $this->anonymized_at;
    }

    /**
     * addAnonymizable adds attributes to clear when the user is anonymized
     */
    public function addAnonymizable($attributes = null)
    {
        $attributes = is_array($attributes) ? $attributes : func_get_args();

        $this->anonymizable = array_merge($this->anonymizable, $attributes);
    }

    /**
     * anonymizeActivityLog removes the IP and email addresses from the user's activity
     * log, and the name when it is anonymizable
     */
    protected function anonymizeActivityLog()
    {
        $removeKeys = ['ip_address', 'user_email', 'merged_user_email'];

        if (array_intersect(['first_name', 'last_name'], $this->anonymizable)) {
            $removeKeys[] = 'user_full_name';
        }

        $table = (new UserLog)->getTable();
        $logs = Db::table($table)->where('user_id', $this->getKey())->get(['id', 'type', 'data']);

        foreach ($logs as $log) {
            $data = json_decode((string) $log->data, true);
            if (!is_array($data)) {
                continue;
            }

            $cleaned = array_except($data, $removeKeys);

            if ($log->type === UserLog::TYPE_SET_EMAIL) {
                $cleaned = array_except($cleaned, ['old_value', 'new_value']);
            }

            if ($cleaned !== $data) {
                Db::table($table)->where('id', $log->id)->update(['data' => json_encode($cleaned)]);
            }
        }
    }
}
