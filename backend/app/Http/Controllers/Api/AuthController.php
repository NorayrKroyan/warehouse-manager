<?php

namespace App\Http\Controllers\Api;

use App\Models\Company;
use App\Models\CompanyUserMembership;
use App\Models\StockLocation;
use App\Models\User;
use App\Services\RegistrationMailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends ApiController
{
    public function __construct(private readonly RegistrationMailService $mail)
    {
    }

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_name' => 'required|string|max:150',
            'registration_number' => 'nullable|string|max:100',
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:190|unique:users,email',
            'phone' => 'nullable|string|max:50',
            'password' => 'required|string|min:8|confirmed',
        ]);

        [$company, $user] = DB::transaction(function () use ($data) {
            $company = Company::create([
                'name' => $data['company_name'],
                'slug' => Str::slug($data['company_name']).'-'.Str::lower(Str::random(6)),
                'registration_number' => $data['registration_number'] ?? null,
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'status' => 'pending',
                'self_registered' => true,
            ]);

            $user = User::create([
                'company_id' => $company->id,
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'role' => 'company_admin',
                'status' => 'pending',
            ]);

            CompanyUserMembership::create([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'role' => 'company_admin',
                'status' => 'pending',
            ]);

            StockLocation::create([
                'company_id' => $company->id,
                'code' => 'MAIN',
                'name' => 'Main Warehouse',
                'type' => 'warehouse',
                'is_main' => true,
                'active' => true,
            ]);

            return [$company, $user];
        });

        $this->mail->registrationSubmitted($company, $user);

        return response()->json([
            'message' => 'Registration submitted. A platform administrator must approve the company before login.',
            'company' => $company,
            'user' => $user,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'device_name' => 'nullable|string|max:100',
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'The supplied credentials are incorrect.']);
        }

        if ($user->status !== 'active') {
            throw ValidationException::withMessages(['email' => 'This user account is pending or disabled.']);
        }

        $companyId = null;

        if (! $user->isSuperAdmin()) {
            $companyId = $user->firstActiveCompanyId();

            if (! $companyId) {
                throw ValidationException::withMessages([
                    'email' => 'This account does not have access to an active company.',
                ]);
            }
        }

        $user->tokens()->delete();
        $token = $user->createToken($data['device_name'] ?? 'web')->plainTextToken;
        $user->update(['last_login_at' => now()]);

        return response()->json([
            'token' => $token,
            'active_company_id' => $companyId,
            'user' => $this->userPayload($user->fresh(), $companyId),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $companyId = null;

        if (! $user->isSuperAdmin()) {
            $companyId = $this->companyId($request);
        }

        return response()->json($this->userPayload($user, $companyId));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    private function userPayload(User $user, ?int $companyId): array
    {
        $memberships = $user->memberships()
            ->with([
                'company:id,name,status',
                'customer:id,code,name',
            ])
            ->orderBy('company_id')
            ->get();

        $selected = $companyId
            ? $memberships->firstWhere('company_id', $companyId)
            : null;

        $payload = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->isSuperAdmin() ? 'super_admin' : $selected?->role,
            'status' => $user->status,
            'last_login_at' => $user->last_login_at,
            'company_id' => $companyId,
            'business_customer_id' => $selected?->business_customer_id,
            'company' => $selected?->company,
            'customer' => $selected?->customer,
            'driver_location' => $companyId ? $user->driverLocationFor($companyId) : null,
            'active_company_id' => $companyId,
            'memberships' => $memberships->map(fn (CompanyUserMembership $membership) => [
                'id' => $membership->id,
                'company_id' => $membership->company_id,
                'company' => $membership->company,
                'role' => $membership->role,
                'status' => $membership->status,
                'business_customer_id' => $membership->business_customer_id,
                'customer' => $membership->customer,
            ])->values(),
        ];

        return $payload;
    }
}
