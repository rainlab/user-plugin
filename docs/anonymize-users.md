# Anonymize Users

Some users can't be deleted because their records must be kept, for example orders and invoices that are kept for accounting. Anonymizing removes the user's personal details but keeps the account, so the records stay linked to it.

## What Gets Removed

- **Sign in details** — the email address is replaced with `user-{id}@deleted.invalid`, the password with a random one, and the two-factor settings, activation code and persist code are cleared, which signs the user out everywhere
- **IP addresses** on the account and in its activity log, along with the email addresses in the log
- **Avatar** — the uploaded file is deleted
- **Mail** — all outgoing mail to the user is blocked
- **Anonymizable attributes** — by default the first name, last name and notes, see below

The account, its groups and its records are kept. An anonymized user can't sign in, and the `anonymized_at` attribute holds the time it was anonymized.

## Backend Usage

To anonymize a user from the admin panel:

1. Navigate to the **Users** list and open the user
2. Click **Anonymize**
3. Confirm the message, which lists the details that will be removed

An activity log entry is recorded, and the user page shows that the user was anonymized.

## Programmatic Usage

You can anonymize a user in code using the `anonymize` method on the User model, wrapped in a transaction so that nothing changes if a step fails.

```php
use RainLab\User\Models\User;

$user = User::find(1);

Db::transaction(function() use ($user) {
    $user->anonymize();
});
```

Use the `isAnonymized` method to check if a user was anonymized.

```php
if ($user->isAnonymized()) {
    // ...
}
```

## Choosing What Gets Removed

The attributes cleared along with the sign in details are listed in the `anonymizable` property. Plugins can change the list to suit their use case. For example, a shop that prints the customer's name on its invoices keeps the name, and clears a phone number that it added to the users table.

```php
use RainLab\User\Models\User;

User::extend(function($model) {
    // Invoices show the customer's name
    $model->anonymizable = array_diff($model->anonymizable, ['first_name', 'last_name']);

    $model->addAnonymizable(['phone']);
});
```

## Extending with Events

Before a user is anonymized, the `rainlab.user.anonymizeUser` event is fired. Plugins that store personal details elsewhere should listen for this event and remove them. The user still has their email address when the event fires, and any attributes changed on the user are saved with the anonymized details.

```php
Event::listen('rainlab.user.anonymizeUser', function($user) {
    \Acme\Newsletter\Models\Subscriber::where('email', $user->email)->delete();

    $user->acme_twitter_handle = null;
});
```

The event receives one argument:

Argument | Description
-------- | -----------
**$user** | The user being anonymized.
