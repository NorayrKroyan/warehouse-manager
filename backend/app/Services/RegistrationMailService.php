<?php

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class RegistrationMailService
{
    public function registrationSubmitted(Company $company, User $user): void
    {
        $loginUrl = rtrim((string) config('app.frontend_url'), '/').'/login';
        $approvalUrl = rtrim((string) config('app.frontend_url'), '/').'/admin/companies';
        $adminEmail = (string) (env('ADMIN_EMAIL') ?: config('mail.from.address'));

        $this->safely(function () use ($adminEmail, $company, $user, $approvalUrl) {
            Mail::raw(
                "A new company registered in Universal Inventory.\n\n".
                "Company: {$company->name}\n".
                "Registration number: ".($company->registration_number ?: 'Not provided')."\n".
                "Administrator: {$user->name}\n".
                "Email: {$user->email}\n".
                "Phone: ".($user->phone ?: 'Not provided')."\n\n".
                "Review and approve the company here:\n{$approvalUrl}",
                fn ($message) => $message
                    ->to($adminEmail)
                    ->subject('New company registration: '.$company->name)
            );
        }, 'admin registration notification', ['company_id' => $company->id]);

        $this->safely(function () use ($company, $user, $loginUrl) {
            Mail::raw(
                "Hello {$user->name},\n\n".
                "Your company {$company->name} was registered successfully.\n".
                "The account is waiting for platform administrator approval.\n".
                "You will receive another email when access is activated.\n\n".
                "Login page: {$loginUrl}\n\n".
                "Universal Inventory",
                fn ($message) => $message
                    ->to($user->email)
                    ->subject('Registration received - Universal Inventory')
            );
        }, 'applicant registration confirmation', [
            'company_id' => $company->id,
            'user_id' => $user->id,
        ]);
    }

    public function companyApproved(Company $company): void
    {
        $loginUrl = rtrim((string) config('app.frontend_url'), '/').'/login';

        $users = User::whereHas('memberships', fn ($query) => $query
            ->where('company_id', $company->id)
            ->where('role', 'company_admin')
            ->where('status', 'active'))
            ->get();

        foreach ($users as $user) {
            $this->safely(function () use ($company, $user, $loginUrl) {
                Mail::raw(
                    "Hello {$user->name},\n\n".
                    "Your company {$company->name} has been approved.\n".
                    "You can now sign in and start using Universal Inventory.\n\n".
                    "Login page: {$loginUrl}\n\n".
                    "Universal Inventory",
                    fn ($message) => $message
                        ->to($user->email)
                        ->subject('Company approved - Universal Inventory')
                );
            }, 'company approval notification', [
                'company_id' => $company->id,
                'user_id' => $user->id,
            ]);
        }
    }

    public function companyCreatedByAdmin(Company $company, User $user): void
    {
        $loginUrl = rtrim((string) config('app.frontend_url'), '/').'/login';

        $this->safely(function () use ($company, $user, $loginUrl) {
            Mail::raw(
                "Hello {$user->name},\n\n".
                "An account was created for {$company->name} in Universal Inventory.\n".
                "Use your email address and the temporary password provided by the platform administrator.\n\n".
                "Login page: {$loginUrl}\n\n".
                "Universal Inventory",
                fn ($message) => $message
                    ->to($user->email)
                    ->subject('Your Universal Inventory account')
            );
        }, 'administrator-created account notification', [
            'company_id' => $company->id,
            'user_id' => $user->id,
        ]);
    }

    public function workerAddedToCompany(Company $company, User $user): void
    {
        $loginUrl = rtrim((string) config('app.frontend_url'), '/').'/login';

        $this->safely(function () use ($company, $user, $loginUrl) {
            Mail::raw(
                "Hello {$user->name},\n\n".
                "Your existing Universal Inventory account was added to {$company->name}.\n".
                "Sign in with your existing email and password, then choose the company from the menu.\n\n".
                "Login page: {$loginUrl}\n\n".
                "Universal Inventory",
                fn ($message) => $message
                    ->to($user->email)
                    ->subject('Company access added - Universal Inventory')
            );
        }, 'worker company assignment notification', [
            'company_id' => $company->id,
            'user_id' => $user->id,
        ]);
    }

    private function safely(callable $callback, string $operation, array $context = []): void
    {
        try {
            $callback();
        } catch (Throwable $exception) {
            Log::warning('Mail sending failed during '.$operation.'.', $context + [
                'exception' => $exception->getMessage(),
            ]);
        }
    }
}
