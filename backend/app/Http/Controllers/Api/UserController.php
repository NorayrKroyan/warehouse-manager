<?php

namespace App\Http\Controllers\Api;

use App\Models\BusinessCustomer;
use App\Models\CompanyUserMembership;
use App\Models\Delivery;
use App\Models\StockLocation;
use App\Models\User;
use App\Services\AuditService;
use App\Services\RegistrationMailService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends ApiController
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly RegistrationMailService $mail
    ) {
    }

    public function index(Request $request)
    {
        $companyId = $this->companyId($request);

        $paginator = CompanyUserMembership::where('company_user_memberships.company_id', $companyId)
            ->with([
                'user:id,name,email,phone,status,last_login_at',
                'customer:id,code,name',
            ])
            ->when($request->role, fn ($query, $role) => $query->where('company_user_memberships.role', $role))
            ->join('users', 'users.id', '=', 'company_user_memberships.user_id')
            ->orderBy('users.name')
            ->select('company_user_memberships.*')
            ->paginate($request->integer('per_page', 50));

        return $paginator->through(
            fn (CompanyUserMembership $membership) => $this->membershipPayload($membership)
        );
    }

    public function store(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate($this->rules());
        $this->validateStoreAssignment($companyId, $data);

        [$user, $membership, $isNewUser] = DB::transaction(function () use ($companyId, $data) {
            $user = User::where('email', $data['email'])->first();
            $isNewUser = ! $user;

            if (! $user && empty($data['password'])) {
                throw ValidationException::withMessages([
                    'password' => 'A temporary password is required when this email is new.',
                ]);
            }

            if ($user) {
                abort_if(
                    CompanyUserMembership::where('company_id', $companyId)
                        ->where('user_id', $user->id)
                        ->exists(),
                    422,
                    'This worker already has access to the selected company.'
                );

                $user->update(array_filter([
                    'name' => $data['name'] ?? null,
                    'phone' => $data['phone'] ?? null,
                    'status' => 'active',
                ], fn ($value) => $value !== null));
            } else {
                $user = User::create([
                    'company_id' => $companyId,
                    'business_customer_id' => $data['role'] === 'customer_user'
                        ? ($data['business_customer_id'] ?? null)
                        : null,
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'phone' => $data['phone'] ?? null,
                    'password' => $data['password'],
                    'role' => $data['role'],
                    'status' => 'active',
                ]);
            }

            $membership = CompanyUserMembership::create([
                'company_id' => $companyId,
                'user_id' => $user->id,
                'business_customer_id' => $data['role'] === 'customer_user'
                    ? ($data['business_customer_id'] ?? null)
                    : null,
                'role' => $data['role'],
                'status' => $data['status'] ?? 'active',
            ]);

            if ($membership->role === 'driver') {
                $this->ensureDriverLocation($companyId, $user);
            }

            return [$user, $membership, $isNewUser];
        });

        $this->audit->log($request, 'user.company_access_added', $user, [
            'company_id' => $companyId,
            'role' => $membership->role,
            'status' => $membership->status,
        ]);

        if (! $isNewUser) {
            $this->mail->workerAddedToCompany($membership->company()->firstOrFail(), $user);
        }

        return response()->json(
            $this->membershipPayload($membership->fresh(['user', 'customer'])),
            201
        );
    }

    public function update(Request $request, User $user)
    {
        $companyId = $this->companyId($request);
        $membership = CompanyUserMembership::where('company_id', $companyId)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $data = $request->validate($this->rules(true, $user));
        $role = $data['role'] ?? $membership->role;
        $status = $data['status'] ?? $membership->status;
        $storeId = $role === 'customer_user'
            ? ($data['business_customer_id'] ?? $membership->business_customer_id)
            : null;

        $this->validateStoreAssignment($companyId, [
            'role' => $role,
            'business_customer_id' => $storeId,
        ]);

        DB::transaction(function () use ($companyId, $data, $role, $status, $storeId, $membership, $user) {
            $userData = [];

            foreach (['name', 'email', 'phone'] as $field) {
                if (array_key_exists($field, $data)) {
                    $userData[$field] = $data[$field];
                }
            }

            if (! empty($data['password'])) {
                $userData['password'] = $data['password'];
            }

            if ($userData) {
                $user->update($userData);
            }

            $membership->update([
                'role' => $role,
                'status' => $status,
                'business_customer_id' => $storeId,
            ]);

            if ($role === 'driver') {
                $this->ensureDriverLocation($companyId, $user);
            }

            if ((int) $user->company_id === $companyId) {
                $user->update([
                    'role' => $role,
                    'business_customer_id' => $storeId,
                ]);
            }

            $hasActiveMembership = $user->memberships()
                ->where('status', 'active')
                ->exists();

            $user->update([
                'status' => $hasActiveMembership ? 'active' : 'disabled',
            ]);
        });

        $this->audit->log($request, 'user.company_access_updated', $user, [
            'company_id' => $companyId,
            'role' => $role,
            'status' => $status,
        ]);

        return $this->membershipPayload(
            $membership->fresh(['user', 'customer'])
        );
    }

    public function destroy(Request $request, User $user)
    {
        $companyId = $this->companyId($request);
        $actorRole = $this->roleFor($request, $companyId);

        abort_unless(
            in_array($actorRole, ['super_admin', 'company_admin'], true),
            403,
            'Only a platform or company administrator can remove workers.'
        );

        $membership = CompanyUserMembership::where('company_id', $companyId)
            ->where('user_id', $user->id)
            ->firstOrFail();

        abort_if(
            $user->id === $request->user()->id,
            422,
            'You cannot remove your own access.'
        );

        $driverLocation = StockLocation::where('company_id', $companyId)
            ->where('user_id', $user->id)
            ->where('type', 'driver')
            ->first();

        abort_if(
            $driverLocation?->balances()->where('quantity', '!=', 0)->exists(),
            422,
            'This driver still has stock. Return the stock to the main warehouse first.'
        );

        abort_if(
            Delivery::where('company_id', $companyId)
                ->where('driver_id', $user->id)
                ->whereIn('status', ['draft', 'loaded', 'in_transit'])
                ->exists(),
            422,
            'This worker has an open delivery. Complete or cancel it first.'
        );

        DB::transaction(function () use ($companyId, $membership, $user, $driverLocation) {
            $membership->delete();

            $locationHasHistory = $driverLocation && (
                Delivery::where('driver_location_id', $driverLocation->id)->exists()
                || \App\Models\StockMovement::where('source_location_id', $driverLocation->id)->exists()
                || \App\Models\StockMovement::where('destination_location_id', $driverLocation->id)->exists()
            );

            if ($driverLocation) {
                if ($locationHasHistory) {
                    $driverLocation->update(['active' => false]);
                } else {
                    $driverLocation->delete();
                }
            }

            if ($user->memberships()->exists()) {
                if ((int) $user->company_id === $companyId) {
                    $replacement = $user->memberships()->orderBy('company_id')->first();
                    $user->update([
                        'company_id' => $replacement?->company_id,
                        'business_customer_id' => $replacement?->business_customer_id,
                        'role' => $replacement?->role ?? $user->role,
                        'status' => $replacement?->status === 'active' ? 'active' : 'disabled',
                    ]);
                }

                return;
            }

            $hasHistory = Delivery::where('driver_id', $user->id)->exists()
                || Delivery::where('created_by', $user->id)->exists()
                || \App\Models\DeliveryDocument::where('uploaded_by', $user->id)->exists()
                || \App\Models\StockMovement::where('created_by', $user->id)->exists();

            $user->tokens()->delete();

            if (! $hasHistory && ! $user->isSuperAdmin()) {
                $user->delete();
                return;
            }

            // Keep foreign-key history valid while removing personal access and reusable credentials.
            $user->update([
                'company_id' => null,
                'business_customer_id' => null,
                'name' => 'Deleted user #'.$user->id,
                'email' => 'deleted+'.$user->id.'+'.now()->timestamp.'@local.invalid',
                'phone' => null,
                'password' => \Illuminate\Support\Str::random(64),
                'status' => 'disabled',
            ]);
        });

        $this->audit->log($request, 'user.company_access_removed', $user, [
            'company_id' => $companyId,
        ]);

        return response()->noContent();
    }

    private function rules(bool $updating = false, ?User $user = null): array
    {
        $emailRule = Rule::unique('users', 'email');

        if ($user) {
            $emailRule->ignore($user->id);
        }

        return [
            'name' => $updating ? 'sometimes|required|string|max:120' : 'required|string|max:120',
            'email' => $updating
                ? ['sometimes', 'required', 'email', 'max:190', $emailRule]
                : ['required', 'email', 'max:190'],
            'phone' => 'nullable|string|max:50',
            'password' => 'nullable|string|min:8',
            'role' => $updating
                ? 'sometimes|required|in:company_admin,warehouse_manager,driver,customer_user'
                : 'required|in:company_admin,warehouse_manager,driver,customer_user',
            'status' => $updating
                ? 'sometimes|required|in:active,disabled'
                : 'required|in:active,disabled',
            'business_customer_id' => 'nullable|integer',
        ];
    }

    private function validateStoreAssignment(int $companyId, array $data): void
    {
        if (($data['role'] ?? null) !== 'customer_user') {
            return;
        }

        $storeId = $data['business_customer_id'] ?? null;
        abort_unless($storeId, 422, 'Select the store this user belongs to.');

        BusinessCustomer::where('company_id', $companyId)
            ->where('active', true)
            ->findOrFail($storeId);
    }

    private function ensureDriverLocation(int $companyId, User $user): StockLocation
    {
        return StockLocation::firstOrCreate(
            [
                'company_id' => $companyId,
                'user_id' => $user->id,
                'type' => 'driver',
            ],
            [
                'code' => 'DRV-'.$user->id,
                'name' => $user->name.' Vehicle',
                'active' => true,
            ]
        );
    }

    private function membershipPayload(CompanyUserMembership $membership): array
    {
        $membership->loadMissing(['user', 'customer']);
        $driverLocation = StockLocation::where('company_id', $membership->company_id)
            ->where('user_id', $membership->user_id)
            ->where('type', 'driver')
            ->first();

        return [
            'id' => $membership->user->id,
            'membership_id' => $membership->id,
            'name' => $membership->user->name,
            'email' => $membership->user->email,
            'phone' => $membership->user->phone,
            'last_login_at' => $membership->user->last_login_at,
            'role' => $membership->role,
            'status' => $membership->status,
            'business_customer_id' => $membership->business_customer_id,
            'customer' => $membership->customer,
            'driver_location' => $driverLocation,
        ];
    }
}
