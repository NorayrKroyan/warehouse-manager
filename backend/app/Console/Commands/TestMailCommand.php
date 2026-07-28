<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

class TestMailCommand extends Command
{
    protected $signature = 'mail:test {email?}';

    protected $description = 'Send a real SMTP test email and display the exact result';

    public function handle(): int
    {
        $recipient = (string) ($this->argument('email') ?: env('ADMIN_EMAIL') ?: config('mail.from.address'));

        $this->line('Mailer: '.config('mail.default'));
        $this->line('Host: '.config('mail.mailers.smtp.host'));
        $this->line('Port: '.config('mail.mailers.smtp.port'));
        $this->line('Scheme: '.(config('mail.mailers.smtp.scheme') ?: 'automatic'));
        $this->line('From: '.config('mail.from.address'));
        $this->line('Recipient: '.$recipient);

        try {
            Mail::raw(
                "Universal Inventory SMTP test was successful.\n\nSent at: ".now()->toDateTimeString(),
                fn ($message) => $message
                    ->to($recipient)
                    ->subject('Universal Inventory SMTP test')
            );
        } catch (Throwable $exception) {
            $this->error('SMTP FAILED');
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('SMTP SUCCESS: test email sent to '.$recipient);

        return self::SUCCESS;
    }
}
