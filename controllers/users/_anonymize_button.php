<?php
    $details = array_map(
        fn($attribute) => str_replace('_', ' ', preg_replace('/_id$/', '', $attribute)),
        array_unique($formModel->anonymizable)
    );

    $message = $details
        ? __("Anonymize this user? Their email, password, two-factor, IP addresses and avatar are removed, along with their :details. Everything else on the account is kept. This can't be undone.", [
            'details' => \Illuminate\Support\Arr::join($details, ', ', ' and ')
        ])
        : __("Anonymize this user? Their email, password, two-factor, IP addresses and avatar are removed. Everything else on the account is kept. This can't be undone.");
?>
<?= Ui::ajaxButton("Anonymize", 'onAnonymizeUser')->icon('icon-eraser')->outline()->danger()
    ->confirmMessage($message) ?>
