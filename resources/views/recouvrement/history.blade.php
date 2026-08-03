@extends('layouts.app')

@section('title', 'Recouvrement — Historique des coupures')

@section('content')
<div class="space-y-4 p-0 md:p-4">

    {{-- Sous-navigation Recouvrement --}}
    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between border-b pb-4"
        style="border-color: var(--color-border-subtle);">
        <div class="flex mt-4 sm:mt-0 space-x-4">
            <a href="{{ route('recouvrement.history') }}"
               class="py-2 px-4 rounded-lg font-semibold transition-colors
                    {{ request()->routeIs('recouvrement.history')
                        ? 'text-primary border-b-2 border-primary'
                        : 'text-secondary hover:text-primary' }}">
                <i class="fas fa-clock-rotate-left mr-2"></i> Historique des coupures
            </a>
        </div>
    </div>

    {{-- Sélecteur de partenaire --}}
    <div class="ui-card">
        <form method="GET" action="{{ route('recouvrement.history') }}" class="flex flex-col sm:flex-row sm:items-end gap-3">
            <div class="flex-1">
                <label class="block text-sm font-medium text-secondary mb-1">
                    <i class="fas fa-building mr-1"></i> Partenaire (lease)
                </label>
                <select name="partner_id" class="ui-select-style w-full" onchange="this.form.submit()">
                    <option value="">— Sélectionner un partenaire —</option>
                    @foreach($partners as $p)
                        <option value="{{ $p->id }}" @selected($selectedPartner && $selectedPartner->id === $p->id)>
                            {{ trim(($p->prenom ?? '').' '.($p->nom ?? '')) ?: ($p->email ?: 'Partenaire sans nom') }}
                            @if($p->email) ({{ $p->email }}) @endif
                        </option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn-primary">
                <i class="fas fa-filter mr-2"></i> Afficher
            </button>
        </form>
    </div>

    @if(! $selectedPartner)
        <div class="ui-card text-center py-10">
            <i class="fas fa-hand-pointer text-3xl text-secondary mb-3"></i>
            <p class="text-secondary">Sélectionnez un partenaire ci-dessus pour voir son historique de coupures lease.</p>
        </div>
    @else

        {{-- KPI --}}
        <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-6 gap-3">
            @php
                $kpis = [
                    ['label' => 'Total (filtré)', 'value' => $summary['total_filtered'] ?? 0, 'icon' => 'fa-list'],
                    ['label' => 'Coupures confirmées', 'value' => $summary['cut_off'] ?? 0, 'icon' => 'fa-plug-circle-xmark'],
                    ['label' => 'En attente', 'value' => ($summary['pending'] ?? 0) + ($summary['waiting_stop'] ?? 0) + ($summary['command_sent'] ?? 0), 'icon' => 'fa-hourglass-half'],
                    ['label' => 'Payé', 'value' => $summary['cancelled_paid'] ?? 0, 'icon' => 'fa-money-bill'],
                    ['label' => 'Pardonné', 'value' => ($summary['cancelled_forgiven_before_cut'] ?? 0) + ($summary['reactivated_after_forgiveness'] ?? 0), 'icon' => 'fa-shield-heart'],
                    ['label' => 'Échecs', 'value' => $summary['failed'] ?? 0, 'icon' => 'fa-triangle-exclamation'],
                ];
            @endphp
            @foreach($kpis as $kpi)
                <div class="ui-card p-3 text-center">
                    <i class="fas {{ $kpi['icon'] }} text-secondary mb-1"></i>
                    <div class="text-2xl font-bold font-orbitron" style="color: var(--color-text);">{{ $kpi['value'] }}</div>
                    <div class="text-[11px] text-secondary uppercase tracking-wide">{{ $kpi['label'] }}</div>
                </div>
            @endforeach
        </div>

        {{-- Filtres --}}
        <div class="ui-card">
            <form method="GET" action="{{ route('recouvrement.history') }}" class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                <input type="hidden" name="partner_id" value="{{ $selectedPartner->id }}">

                <div class="sm:col-span-2">
                    <label class="block text-sm font-medium text-secondary mb-1">Recherche</label>
                    <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" class="ui-input-style w-full"
                        placeholder="Immatriculation, chauffeur, lease, contrat...">
                </div>

                <div>
                    <label class="block text-sm font-medium text-secondary mb-1">Statut</label>
                    <select name="status" class="ui-select-style w-full">
                        @foreach($availableStatuses as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="flex items-end gap-2">
                    <button type="submit" class="btn-primary w-full">
                        <i class="fas fa-filter mr-2"></i> Filtrer
                    </button>
                    <a href="{{ route('recouvrement.history', ['partner_id' => $selectedPartner->id]) }}" class="btn-secondary">
                        Reset
                    </a>
                </div>
            </form>
        </div>

        {{-- Tableau --}}
        <div class="ui-card">
            <h2 class="text-xl font-bold font-orbitron mb-4" style="color: var(--color-text);">
                Historique — {{ trim(($selectedPartner->prenom ?? '').' '.($selectedPartner->nom ?? '')) }}
            </h2>

            <div class="ui-table-container shadow-md">
                <table class="ui-table w-full">
                    <thead>
                        <tr>
                            <th>Date planifiée</th>
                            <th>Véhicule</th>
                            <th>Chauffeur</th>
                            <th>Contrat</th>
                            <th>Montant dû</th>
                            <th>Statut</th>
                            <th>Raison</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($history as $h)
                            @php
                                $tone = $historyService->getStatusTone($h->status);
                                $toneClass = match($tone) {
                                    'cut' => 'bg-red-500 text-white',
                                    'cancelled' => 'bg-gray-400 text-white',
                                    'success' => 'bg-green-500 text-white',
                                    'failed' => 'bg-red-600 text-white',
                                    'sent', 'waiting' => 'bg-blue-500 text-white',
                                    default => 'bg-yellow-400 text-black',
                                };
                                $snapshot = $h->payment_status_snapshot ?? [];
                                $driverName = data_get($snapshot, 'chauffeur_nom_complet');
                                $resteAPayer = data_get($snapshot, 'reste_a_payer');
                            @endphp
                            <tr>
                                <td class="text-sm">{{ optional($h->scheduled_for)->format('d/m/Y H:i') }}</td>
                                <td>
                                    <div class="flex flex-col leading-tight">
                                        <span class="font-semibold">{{ $h->vehicle?->immatriculation ?? '—' }}</span>
                                        <span class="text-xs text-secondary">{{ trim(($h->vehicle?->marque ?? '').' '.($h->vehicle?->model ?? '')) }}</span>
                                    </div>
                                </td>
                                <td class="text-sm">{{ $driverName ?: '—' }}</td>
                                @php
                                    $contractLabel = $h->type_contrat_label ?: $h->contractLink?->type_contrat_label;
                                    $contractLabel = $contractLabel && ! str_starts_with($contractLabel, 'Contrat #') ? $contractLabel : 'Contrat';
                                @endphp
                                <td class="text-sm">{{ $contractLabel }}</td>
                                <td class="text-sm">{{ $resteAPayer !== null ? number_format((float) $resteAPayer, 0, ',', ' ') . ' FCFA' : '—' }}</td>
                                <td>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $toneClass }}">
                                        {{ $historyService->getStatusLabel($h->status) }}
                                    </span>
                                </td>
                                <td class="text-xs text-secondary max-w-md">{{ \Illuminate\Support\Str::limit($h->reason, 140) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-secondary py-6">Aucune coupure pour ce partenaire sur cette période.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $history?->appends(request()->query())->links() }}
            </div>
        </div>
    @endif

</div>
@endsection
