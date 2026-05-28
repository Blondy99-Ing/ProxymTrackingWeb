@extends('layouts.app')

@section('title', 'Comptes Tracking')

@php
    $typeLabels = [
        \App\Models\User::PARTNER_TYPE_SIMPLE => 'Partenaire simple',
        \App\Models\User::PARTNER_TYPE_LEASE => 'Partenaire Lease',
    ];

    $syncLabels = [
        null => ['label' => 'Non synchronisé', 'class' => 'warn'],
        '' => ['label' => 'Non synchronisé', 'class' => 'warn'],
        'PENDING' => ['label' => 'En attente', 'class' => 'warn'],
        'SYNCED' => ['label' => 'Synchronisé', 'class' => 'ok'],
        'FAILED' => ['label' => 'Échec', 'class' => 'bad'],
        'ARCHIVED' => ['label' => 'Archivé', 'class' => 'neutral'],
    ];
@endphp

@section('content')
<style>
    .account-muted { color: var(--color-text-muted, #64748b); font-size: .78rem; }
    .account-badge { display:inline-flex; align-items:center; gap:.35rem; padding:.25rem .55rem; border-radius:999px; font-size:.72rem; font-weight:700; border:1px solid transparent; white-space:nowrap; }
    .account-badge.partner { color:#9a3412; background:rgba(249,115,22,.12); border-color:rgba(249,115,22,.28); }
    .account-badge.lease { color:#7c2d12; background:rgba(234,88,12,.16); border-color:rgba(234,88,12,.32); }
    .account-badge.primary { color:#1d4ed8; background:rgba(59,130,246,.12); border-color:rgba(59,130,246,.28); }
    .account-badge.ok { color:#15803d; background:rgba(34,197,94,.12); border-color:rgba(34,197,94,.28); }
    .account-badge.warn { color:#a16207; background:rgba(234,179,8,.13); border-color:rgba(234,179,8,.3); }
    .account-badge.bad { color:#b91c1c; background:rgba(239,68,68,.12); border-color:rgba(239,68,68,.3); }
    .account-badge.neutral { color:#475569; background:rgba(100,116,139,.12); border-color:rgba(100,116,139,.25); }
    .account-action-btn { border:0; background:transparent; padding:.45rem; border-radius:.6rem; transition:.15s ease; }
    .account-action-btn:hover { background:rgba(148,163,184,.12); }
    .account-modal-box { max-height:92vh; display:flex; flex-direction:column; }
    .account-modal-body { overflow-y:auto; padding-right:.25rem; }
    .account-modal-body::-webkit-scrollbar { width:7px; }
    .account-modal-body::-webkit-scrollbar-thumb { background:rgba(148,163,184,.55); border-radius:999px; }
    .account-alert { border-radius:.85rem; padding:.85rem 1rem; margin-bottom:1rem; font-size:.9rem; }
    .account-alert.success { background:rgba(22,163,74,.1); color:#15803d; border:1px solid rgba(22,163,74,.25); }
    .account-alert.error { background:rgba(220,38,38,.1); color:#b91c1c; border:1px solid rgba(220,38,38,.25); }
</style>

<div class="space-y-8 p-4 md:p-8">
    <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center border-b border-border-subtle pb-4">
        <div>
            <h1 class="text-2xl md:text-3xl font-bold font-orbitron" style="color: var(--color-text);">
                Comptes Tracking
            </h1>
            <p class="text-secondary mt-1">
                Création des partenaires, partenaires Lease et utilisateurs principaux.
            </p>
        </div>
        <div class="flex mt-4 sm:mt-0 space-x-4">
            <a href="{{ route('tracking.users') }}" class="py-2 px-4 rounded-lg font-semibold text-primary border-b-2 border-primary transition-colors">
                <i class="fas fa-users mr-2"></i> Comptes
            </a>
            <a href="{{ route('employes.index') }}" class="py-2 px-4 rounded-lg font-semibold text-secondary hover:text-primary transition-colors">
                <i class="fas fa-user-tie mr-2"></i> Employés
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="account-alert success"><strong>Succès :</strong> {{ session('success') }}</div>
    @endif

    @if(session('error'))
        <div class="account-alert error"><strong>Erreur :</strong> {{ session('error') }}</div>
    @endif

    @if($errors->any())
        <div class="account-alert error">
            <strong>Le formulaire contient des erreurs :</strong>
            <ul class="mt-2 list-disc list-inside text-sm">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="ui-card">
        <div class="flex flex-col md:flex-row md:justify-between md:items-center gap-3 mb-6">
            <div>
                <h2 class="text-xl font-bold font-orbitron" style="color: var(--color-text);">Liste des comptes</h2>
                <p class="account-muted mt-1">
                    Lease Partner : rôle Keycloak tracking gestionnaire_plateforme + rôle Keycloak recouvrement PARTNER_ADMIN.
                </p>
            </div>
            <button type="button" id="openAddModalBtn" class="btn-primary text-sm">
                <i class="fas fa-plus mr-2"></i> Nouveau compte
            </button>
        </div>

        <div class="ui-table-container shadow-md">
            <table id="usersTable" class="ui-table w-full">
                <thead>
                    <tr>
                        <th>Compte</th>
                        <th>Nom</th>
                        <th>Téléphone</th>
                        <th>Email</th>
                        <th>Ville</th>
                        <th>Keycloak</th>
                        <th>Photo</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($users ?? [] as $user)
                        @php
                            $isPrimary = $user->isPrimaryTrackingUser();
                            $accountKind = $isPrimary ? 'PRIMARY_USER' : 'PARTNER';
                            $type = $user->type_partner ?: \App\Models\User::PARTNER_TYPE_SIMPLE;
                            $badgeClass = $isPrimary ? 'primary' : ($type === \App\Models\User::PARTNER_TYPE_LEASE ? 'lease' : 'partner');
                            $accountLabel = $isPrimary ? 'Utilisateur principal' : ($typeLabels[$type] ?? 'Partenaire');
                            $syncStatus = $syncLabels[$user->keycloak_sync_status ?? 'PENDING'] ?? ['label' => $user->keycloak_sync_status ?: 'Non synchronisé', 'class' => 'warn'];
                            $thumbUrl = $user->photo_url ?: 'https://placehold.co/40x40/F58220/ffffff?text=NP';
                            $fullName = trim(($user->prenom ?? '').' '.($user->nom ?? ''));
                            $emailForEdit = str_ends_with((string) $user->email, '@fleetra.local') ? '' : (string) $user->email;
                            $userPayload = [
                                'id' => $user->id,
                                'account_kind' => $accountKind,
                                'nom' => $user->nom,
                                'prenom' => $user->prenom,
                                'phone' => $user->phone,
                                'email' => $emailForEdit,
                                'ville' => $user->ville,
                                'quartier' => $user->quartier,
                                'type_partner' => $type,
                            ];
                        @endphp
                        <tr class="hover:bg-hover-subtle transition-colors">
                            <td>
                                <span class="account-badge {{ $badgeClass }}">
                                    <i class="fas {{ $isPrimary ? 'fa-user' : ($type === \App\Models\User::PARTNER_TYPE_LEASE ? 'fa-file-invoice-dollar' : 'fa-map-marked-alt') }}"></i>
                                    {{ $accountLabel }}
                                </span>
                            </td>
                            <td style="color: var(--color-text);">
                                <strong>{{ $user->nom }} {{ $user->prenom }}</strong><br>
                                <small class="account-muted">{{ $user->role?->name ?? $user->role?->slug }}</small>
                            </td>
                            <td class="text-secondary">{{ $user->phone }}</td>
                            <td>{{ $user->displayEmail() }}</td>
                            <td>{{ $user->ville ?: '—' }}</td>
                            <td><span class="account-badge {{ $syncStatus['class'] }}">{{ $syncStatus['label'] }}</span></td>
                            <td><img src="{{ $thumbUrl }}" alt="Photo" class="h-10 w-10 object-cover rounded-full border border-border-subtle"></td>
                            <td class="space-x-1 whitespace-nowrap">
                                <a href="{{ route('users.profile', ['id' => $user->id]) }}" class="text-blue-500 hover:text-blue-700 p-2" title="Voir les détails"><i class="fas fa-eye"></i></a>
                                <button class="account-action-btn text-yellow-500 hover:text-yellow-700 btn-edit" data-user='@json($userPayload)' title="Modifier"><i class="fas fa-edit"></i></button>
                                <button class="account-action-btn text-indigo-500 hover:text-indigo-700 btn-password" data-password-url="{{ route('tracking.users.password', $user->id) }}" data-name="{{ $fullName }}" title="Changer le mot de passe"><i class="fas fa-key"></i></button>
                                <form action="{{ route('tracking.users.destroy', $user->id) }}" method="POST" class="inline-block" onsubmit="return confirm('Archiver ce compte ? Il sera désactivé dans Keycloak mais restera en base.')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="account-action-btn text-red-500 hover:text-red-700" title="Archiver"><i class="fas fa-archive"></i></button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

<div id="userModal" class="fixed inset-0 bg-black bg-opacity-75 hidden z-[9999] flex items-center justify-center transition-opacity duration-300">
    <div class="account-modal-box bg-card rounded-2xl w-full max-w-2xl p-6 relative shadow-lg transform transition-transform duration-300 scale-95 opacity-0 ui-card">
        <button id="closeModalBtn" class="absolute top-4 right-4 text-secondary hover:text-red-500 text-xl font-bold transition-colors">&times;</button>
        <h2 id="modalTitle" class="text-xl font-bold font-orbitron mb-2" style="color: var(--color-text);">Ajouter un compte</h2>
        <p class="account-muted mb-4">Le téléphone sera l’identifiant Keycloak. L’email est optionnel.</p>

        <form id="userForm" action="{{ route('tracking.users.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4 account-modal-body">
            @csrf
            <input type="hidden" id="userId" value="">
            <div id="methodSpoofContainer"></div>

            <div>
                <label class="block text-sm font-medium text-secondary">Type de compte</label>
                <select id="account_kind" name="account_kind" class="ui-input-style mt-1" required>
                    <option value="PARTNER">Partenaire</option>
                    <option value="PRIMARY_USER">Utilisateur principal particulier</option>
                </select>
            </div>

            <div id="partnerTypeBlock">
                <label class="block text-sm font-medium text-secondary">Type de partenaire</label>
                <select id="type_partner" name="type_partner" class="ui-input-style mt-1">
                    <option value="{{ \App\Models\User::PARTNER_TYPE_SIMPLE }}">Partenaire simple</option>
                    <option value="{{ \App\Models\User::PARTNER_TYPE_LEASE }}">Partenaire Lease</option>
                </select>
                <p class="account-muted mt-1">Lease Partner reçoit aussi le rôle Keycloak recouvrement_app : PARTNER_ADMIN.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="nom" class="block text-sm font-medium text-secondary">Nom / Raison sociale</label>
                    <input type="text" id="nom" name="nom" class="ui-input-style mt-1" required>
                </div>
                <div>
                    <label for="prenom" class="block text-sm font-medium text-secondary">Prénom / Responsable</label>
                    <input type="text" id="prenom" name="prenom" class="ui-input-style mt-1">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="phone" class="block text-sm font-medium text-secondary">Téléphone / Username</label>
                    <input type="tel" id="phone" name="phone" class="ui-input-style mt-1" required placeholder="+237...">
                </div>
                <div>
                    <label for="email" class="block text-sm font-medium text-secondary">Email optionnel</label>
                    <input type="email" id="email" name="email" class="ui-input-style mt-1" placeholder="optionnel">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="ville" class="block text-sm font-medium text-secondary">Ville</label>
                    <input type="text" id="ville" name="ville" class="ui-input-style mt-1">
                </div>
                <div>
                    <label for="quartier" class="block text-sm font-medium text-secondary">Quartier / Adresse</label>
                    <input type="text" id="quartier" name="quartier" class="ui-input-style mt-1">
                </div>
            </div>

            <div id="passwordFields" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="password" class="block text-sm font-medium text-secondary">Mot de passe</label>
                    <input type="password" id="password" name="password" class="ui-input-style mt-1">
                </div>
                <div>
                    <label for="password_confirmation" class="block text-sm font-medium text-secondary">Confirmation</label>
                    <input type="password" id="password_confirmation" name="password_confirmation" class="ui-input-style mt-1">
                </div>
            </div>

            <div>
                <label for="photo" class="block text-sm font-medium text-secondary">Photo / logo</label>
                <input type="file" id="photo" name="photo" accept="image/*" class="ui-input-style mt-1">
            </div>

            <div class="flex justify-end gap-3 pt-3 border-t border-border-subtle">
                <button type="button" id="cancelModalBtn" class="btn-secondary">Annuler</button>
                <button type="submit" id="submitBtn" class="btn-primary">Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<div id="passwordModal" class="fixed inset-0 bg-black bg-opacity-75 hidden z-[9999] flex items-center justify-center">
    <div class="bg-card rounded-2xl w-full max-w-md p-6 relative shadow-lg ui-card">
        <button id="closePasswordModalBtn" class="absolute top-4 right-4 text-secondary hover:text-red-500 text-xl font-bold">&times;</button>
        <h2 class="text-xl font-bold font-orbitron mb-2" style="color: var(--color-text);">Changer le mot de passe</h2>
        <p id="passwordAccountName" class="account-muted mb-4"></p>
        <form id="passwordForm" method="POST" class="space-y-4">
            @csrf
            @method('PATCH')
            <div>
                <label class="block text-sm font-medium text-secondary">Nouveau mot de passe</label>
                <input type="password" name="password" class="ui-input-style mt-1" required>
            </div>
            <div>
                <label class="block text-sm font-medium text-secondary">Confirmation</label>
                <input type="password" name="password_confirmation" class="ui-input-style mt-1" required>
            </div>
            <div class="flex justify-end gap-3 pt-3 border-t border-border-subtle">
                <button type="button" id="cancelPasswordModalBtn" class="btn-secondary">Annuler</button>
                <button type="submit" class="btn-primary">Mettre à jour</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const userModal = document.getElementById('userModal');
    const userBox = userModal?.querySelector('.account-modal-box');
    const userForm = document.getElementById('userForm');
    const methodSpoof = document.getElementById('methodSpoofContainer');
    const modalTitle = document.getElementById('modalTitle');
    const submitBtn = document.getElementById('submitBtn');
    const accountKind = document.getElementById('account_kind');
    const partnerTypeBlock = document.getElementById('partnerTypeBlock');
    const typePartner = document.getElementById('type_partner');
    const passwordFields = document.getElementById('passwordFields');
    const passwordInput = document.getElementById('password');
    const passwordConfirm = document.getElementById('password_confirmation');

    const storeUrl = @json(route('tracking.users.store'));

    function togglePartnerType() {
        const isPrimary = accountKind.value === 'PRIMARY_USER';
        partnerTypeBlock.style.display = isPrimary ? 'none' : 'block';
        typePartner.disabled = isPrimary;
    }

    function openModal() {
        userModal.classList.remove('hidden');
        setTimeout(() => userBox.classList.remove('scale-95', 'opacity-0'), 10);
    }

    function closeModal() {
        userBox.classList.add('scale-95', 'opacity-0');
        setTimeout(() => userModal.classList.add('hidden'), 120);
    }

    function resetAdd() {
        userForm.reset();
        userForm.action = storeUrl;
        methodSpoof.innerHTML = '';
        modalTitle.textContent = 'Ajouter un compte';
        submitBtn.textContent = 'Créer';
        passwordFields.style.display = 'grid';
        passwordInput.required = true;
        passwordConfirm.required = true;
        accountKind.disabled = false;
        togglePartnerType();
    }

    document.getElementById('openAddModalBtn')?.addEventListener('click', () => { resetAdd(); openModal(); });
    document.getElementById('closeModalBtn')?.addEventListener('click', closeModal);
    document.getElementById('cancelModalBtn')?.addEventListener('click', closeModal);
    accountKind?.addEventListener('change', togglePartnerType);

    document.querySelectorAll('.btn-edit').forEach(button => {
        button.addEventListener('click', () => {
            const user = JSON.parse(button.dataset.user || '{}');
            userForm.action = `/tracking/users/${user.id}`;
            methodSpoof.innerHTML = '<input type="hidden" name="_method" value="PUT">';
            modalTitle.textContent = 'Modifier le compte';
            submitBtn.textContent = 'Mettre à jour';
            passwordFields.style.display = 'none';
            passwordInput.required = false;
            passwordConfirm.required = false;
            accountKind.value = user.account_kind || 'PARTNER';
            accountKind.disabled = true;
            document.getElementById('nom').value = user.nom || '';
            document.getElementById('prenom').value = user.prenom || '';
            document.getElementById('phone').value = user.phone || '';
            document.getElementById('email').value = user.email || '';
            document.getElementById('ville').value = user.ville || '';
            document.getElementById('quartier').value = user.quartier || '';
            typePartner.value = user.type_partner || @json(\App\Models\User::PARTNER_TYPE_SIMPLE);
            togglePartnerType();
            openModal();
        });
    });

    const passwordModal = document.getElementById('passwordModal');
    const passwordForm = document.getElementById('passwordForm');
    const passwordName = document.getElementById('passwordAccountName');

    function closePasswordModal() { passwordModal.classList.add('hidden'); }

    document.querySelectorAll('.btn-password').forEach(button => {
        button.addEventListener('click', () => {
            passwordForm.action = button.dataset.passwordUrl;
            passwordName.textContent = button.dataset.name || '';
            passwordForm.reset();
            passwordModal.classList.remove('hidden');
        });
    });

    document.getElementById('closePasswordModalBtn')?.addEventListener('click', closePasswordModal);
    document.getElementById('cancelPasswordModalBtn')?.addEventListener('click', closePasswordModal);

    togglePartnerType();

    @if($errors->any())
        openModal();
    @endif
});
</script>
@endpush
