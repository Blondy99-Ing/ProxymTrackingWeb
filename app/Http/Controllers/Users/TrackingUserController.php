<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\StorePartnerUserRequest;
use App\Http\Requests\Users\UpdatePartnerPasswordRequest;
use App\Http\Requests\Users\UpdatePartnerUserRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Users\PartnerUserAccountService;
use App\Services\Users\TrackingUserAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

class TrackingUserController extends Controller
{
    public function __construct(
        private readonly PartnerUserAccountService $partners,
        private readonly TrackingUserAccountService $trackingUsers
    ) {
    }

    public function index()
    {
        $users = User::with('role')
            ->whereNull('partner_id')
            ->whereHas('role', function ($query) {
                $query->whereIn('slug', ['gestionnaire_plateforme', 'utilisateur_principale']);
            })
            ->where(function ($query) {
                $query->whereNull('keycloak_sync_status')
                    ->orWhere('keycloak_sync_status', '!=', User::KEYCLOAK_SYNC_ARCHIVED);
            })
            ->orderBy('nom')
            ->get();

        $partnerRole = Role::where('slug', 'gestionnaire_plateforme')->first();
        $primaryRole = Role::where('slug', 'utilisateur_principale')->first();

        return view('users.tracking_users', compact('users', 'partnerRole', 'primaryRole'));
    }

    public function store(StorePartnerUserRequest $request): RedirectResponse
    {
        $payload = $request->validated();
        $accountKind = $payload['account_kind'] ?? 'PARTNER';

        try {
            $user = $accountKind === 'PRIMARY_USER'
                ? $this->trackingUsers->createPrimaryUser($payload, $request->file('photo'))
                : $this->partners->createPartner($payload, $request->file('photo'));

            return redirect()
                ->route('tracking.users')
                ->with('success', $user->accountKindLabel() . " {$user->prenom} {$user->nom} créé avec succès.");
        } catch (\Throwable $e) {
            Log::error('[TRACKING_USER_STORE_FAILED]', [
                'account_kind' => $accountKind,
                'error' => $e->getMessage(),
                'payload' => $request->except(['password', 'password_confirmation', 'photo']),
            ]);

            return back()
                ->withInput($request->except(['password', 'password_confirmation']))
                ->with('error', 'Création échouée : ' . $e->getMessage());
        }
    }

    public function update(UpdatePartnerUserRequest $request, User $trackingUser): RedirectResponse
    {
        try {
            $user = $trackingUser->isPrimaryTrackingUser()
                ? $this->trackingUsers->updatePrimaryUser($trackingUser, $request->validated(), $request->file('photo'))
                : $this->partners->updatePartner($trackingUser, $request->validated(), $request->file('photo'));

            return redirect()
                ->route('tracking.users')
                ->with('success', $user->accountKindLabel() . " {$user->prenom} {$user->nom} mis à jour avec succès.");
        } catch (\Throwable $e) {
            Log::error('[TRACKING_USER_UPDATE_FAILED]', [
                'user_id' => $trackingUser->id,
                'error' => $e->getMessage(),
                'payload' => $request->except(['photo']),
            ]);

            return back()
                ->withInput()
                ->with('error', 'Modification échouée : ' . $e->getMessage());
        }
    }

    public function updatePassword(UpdatePartnerPasswordRequest $request, User $trackingUser): RedirectResponse
    {
        try {
            $trackingUser->isPrimaryTrackingUser()
                ? $this->trackingUsers->updatePassword($trackingUser, (string) $request->validated('password'))
                : $this->partners->updatePassword($trackingUser, (string) $request->validated('password'));

            return redirect()
                ->route('tracking.users')
                ->with('success', 'Mot de passe mis à jour avec succès.');
        } catch (\Throwable $e) {
            Log::error('[TRACKING_USER_PASSWORD_UPDATE_FAILED]', [
                'user_id' => $trackingUser->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', 'Modification du mot de passe échouée : ' . $e->getMessage());
        }
    }

    public function destroy(User $trackingUser): RedirectResponse
    {
        try {
            $trackingUser->isPrimaryTrackingUser()
                ? $this->trackingUsers->archivePrimaryUser($trackingUser)
                : $this->partners->archivePartner($trackingUser);

            return redirect()
                ->route('tracking.users')
                ->with('success', 'Compte archivé avec succès.');
        } catch (\Throwable $e) {
            Log::error('[TRACKING_USER_ARCHIVE_FAILED]', [
                'user_id' => $trackingUser->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', 'Archivage échoué : ' . $e->getMessage());
        }
    }
}
