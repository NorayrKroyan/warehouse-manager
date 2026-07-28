<?php

namespace App\Http\Controllers\Api;

use App\Models\Company;
use App\Models\CompanyUserMembership;
use App\Models\StockLocation;
use App\Models\User;
use App\Services\AuditService;
use App\Services\RegistrationMailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class CompanyController extends ApiController
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly RegistrationMailService $mail
    ) {
    }

    public function index(Request $request)
    {
        return Company::withCount([
            'memberships as users_count',
            'products',
            'customers',
        ])->latest()->paginate($request->integer('per_page', 20));
    }

    public function show(Company $company)
    {
        return $company
            ->loadCount([
                'memberships as users_count',
                'products',
                'customers',
            ])
            ->load(['memberships.user:id,name,email,phone']);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'registration_number' => 'nullable|string|max:100',
            'email' => 'required|email|max:190',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:1000',
            'admin_name' => 'required|string|max:120',
            'admin_email' => 'required|email|max:190',
            'admin_password' => 'nullable|string|min:8',
        ]);

        [$company, $admin, $isNewUser] = DB::transaction(function () use ($data, $request) {
            $admin = User::where('email', $data['admin_email'])->first();
            $isNewUser = ! $admin;

            if (! $admin && empty($data['admin_password'])) {
                throw ValidationException::withMessages([
                    'admin_password' => 'A temporary password is required for a new administrator email.',
                ]);
            }

            $company = Company::create([
                'name' => $data['name'],
                'slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(6)),
                'registration_number' => $data['registration_number'] ?? null,
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'status' => 'active',
                'self_registered' => false,
                'approved_at' => now(),
                'approved_by' => $request->user()->id,
            ]);

            if (! $admin) {
                $admin = User::create([
                    'company_id' => $company->id,
                    'name' => $data['admin_name'],
                    'email' => $data['admin_email'],
                    'password' => $data['admin_password'],
                    'role' => 'company_admin',
                    'status' => 'active',
                ]);
            } else {
                $admin->update([
                    'name' => $data['admin_name'],
                    'status' => 'active',
                ]);
            }

            CompanyUserMembership::create([
                'company_id' => $company->id,
                'user_id' => $admin->id,
                'role' => 'company_admin',
                'status' => 'active',
            ]);

            StockLocation::create([
                'company_id' => $company->id,
                'code' => 'MAIN',
                'name' => 'Main Warehouse',
                'type' => 'warehouse',
                'is_main' => true,
                'active' => true,
            ]);

            return [$company, $admin, $isNewUser];
        });

        $this->audit->log($request, 'company.created', $company);

        if ($isNewUser) {
            $this->mail->companyCreatedByAdmin($company, $admin);
        } else {
            $this->mail->workerAddedToCompany($company, $admin);
        }

        return response()->json(
            $company->loadCount(['memberships as users_count', 'products', 'customers']),
            201
        );
    }

    public function approve(Request $request, Company $company)
    {
        DB::transaction(function () use ($company, $request) {
            $company->update([
                'status' => 'active',
                'approved_at' => now(),
                'approved_by' => $request->user()->id,
            ]);

            $memberships = $company->memberships()->where('status', 'pending')->get();
            $company->memberships()->where('status', 'pending')->update(['status' => 'active']);

            User::whereIn('id', $memberships->pluck('user_id'))
                ->where('status', 'pending')
                ->update(['status' => 'active']);
        });

        $this->audit->log($request, 'company.approved', $company);
        $this->mail->companyApproved($company);

        return $company->fresh()->loadCount([
            'memberships as users_count',
            'products',
            'customers',
        ]);
    }

    public function updateStatus(Request $request, Company $company)
    {
        $data = $request->validate([
            'status' => 'required|in:active,suspended,rejected',
        ]);

        $company->update($data);
        $this->audit->log($request, 'company.status_changed', $company, $data);

        return $company;
    }
    public function testMail(Request $request)
    {
        $data = $request->validate([
            'email' => 'nullable|email|max:190',
        ]);

        $recipient = $data['email'] ?? (string) env('ADMIN_EMAIL', config('mail.from.address'));

        try {
            Mail::raw(
                "Universal Inventory SMTP test was successful.\n\nSent at: ".now()->toDateTimeString(),
                fn ($message) => $message
                    ->to($recipient)
                    ->subject('Universal Inventory SMTP test')
            );
        } catch (Throwable $exception) {
            return response()->json([
                'message' => 'Email could not be sent: '.$exception->getMessage(),
            ], 422);
        }

        return response()->json([
            'message' => 'Test email sent to '.$recipient.'.',
        ]);
    }

    public function destroy(Request $request, Company $company)
    {
        $memberIds = $company->memberships()->pluck('user_id')->unique()->values();
        $deliveryIds = DB::table('deliveries')
            ->where('company_id', $company->id)
            ->pluck('id');

        $this->audit->log($request, 'company.deleted', $company, [
            'name' => $company->name,
            'users_count' => $memberIds->count(),
        ]);

        Storage::disk('public')->deleteDirectory('delivery-documents/'.$company->id);

        DB::transaction(function () use ($company, $deliveryIds) {
            if ($deliveryIds->isNotEmpty()) {
                DB::table('delivery_documents')->whereIn('delivery_id', $deliveryIds)->delete();
                DB::table('delivery_items')->whereIn('delivery_id', $deliveryIds)->delete();
            }

            DB::table('deliveries')->where('company_id', $company->id)->delete();
            DB::table('stock_movements')->where('company_id', $company->id)->delete();
            DB::table('stock_balances')->where('company_id', $company->id)->delete();
            DB::table('company_user_memberships')->where('company_id', $company->id)->delete();
            DB::table('stock_locations')->where('company_id', $company->id)->delete();
            DB::table('products')->where('company_id', $company->id)->delete();
            DB::table('business_customers')->where('company_id', $company->id)->delete();
            DB::table('companies')->where('id', $company->id)->delete();
        });

        User::whereIn('id', $memberIds)->get()->each(function (User $user) {
            if ($user->isSuperAdmin() || $user->memberships()->exists()) {
                return;
            }

            $user->tokens()->delete();
            $user->delete();
        });

        return response()->noContent();
    }

}
