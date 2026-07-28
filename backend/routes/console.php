<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

Artisan::command('inspire', fn () => $this->comment('Inventory with accountability.'));

Artisan::command('mail:test {email?}', function () {
    $recipient = $this->argument('email') ?: env('ADMIN_EMAIL') ?: config('mail.from.address');

    Mail::raw(
        'Mail.ru SMTP is configured correctly for Universal Inventory.',
        fn ($message) => $message->to($recipient)->subject('Universal Inventory SMTP test')
    );

    $this->info('Test email sent to '.$recipient);
})->purpose('Send a test email using the configured SMTP connection.');
