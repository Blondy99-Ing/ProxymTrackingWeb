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

    @php
        $period = $filters['period'] ?? '';
    @endphp

    {{-- Partenaire + filtres : un seul formulaire, tout s'applique automatiquement --}}
    <div class="ui-card">
        <form method="GET" action="{{ route('recouvrement.history') }}" id="recouvrementFiltersForm" class="space-y-3">

            <div>
                <label class="block text-sm font-medium text-secondary mb-1">
                    <i class="fas fa-building mr-1"></i> Partenaire (lease)
                </label>
                <select name="partner_id" class="ui-select-style w-full" data-autosubmit>
                    <option value="">— Sélectionner un partenaire —</option>
                    @foreach($partners as $p)
                        <option value="{{ $p->id }}" @selected($selectedPartner && $selectedPartner->id === $p->id)>
                            {{ trim(($p->prenom ?? '').' '.($p->nom ?? '')) ?: ($p->email ?: 'Partenaire sans nom') }}
                            @if($p->email) ({{ $p->email }}) @endif
                        </option>
                    @endforeach
                </select>
            </div>

            @if($selectedPartner)
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block text-sm font-medium text-secondary mb-1">Recherche</label>
                        <input type="text" name="search" id="recouvrementSearchInput" value="{{ $filters['search'] ?? '' }}"
                            class="ui-input-style w-full" autocomplete="off"
                            placeholder="Immatriculation, chauffeur, contrat...">
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-secondary mb-1">Statut</label>
                        <select name="status" class="ui-select-style w-full" data-autosubmit>
                            @foreach($availableStatuses as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-secondary mb-1">Période</label>
                        <select name="period" id="recouvrementPeriodSelect" class="ui-select-style w-full" data-autosubmit>
                            <option value="" @selected($period === '')>Toutes les dates</option>
                            <option value="today" @selected($period === 'today')>Aujourd'hui</option>
                            <option value="yesterday" @selected($period === 'yesterday')>Hier</option>
                            <option value="this_week" @selected($period === 'this_week')>Cette semaine</option>
                            <option value="this_month" @selected($period === 'this_month')>Ce mois-ci</option>
                            <option value="this_year" @selected($period === 'this_year')>Cette année</option>
                            <option value="specific_date" @selected($period === 'specific_date')>Date précise</option>
                            <option value="range" @selected($period === 'range')>Plage de dates</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                    <div id="recouvrementSpecificDateWrap" class="{{ $period === 'specific_date' ? '' : 'hidden' }}">
                        <label class="block text-sm font-medium text-secondary mb-1">Date</label>
                        <input type="date" name="specific_date" value="{{ $filters['specific_date'] ?? '' }}"
                            class="ui-input-style w-full" data-autosubmit>
                    </div>

                    <div id="recouvrementDateFromWrap" class="{{ $period === 'range' ? '' : 'hidden' }}">
                        <label class="block text-sm font-medium text-secondary mb-1">Du</label>
                        <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}"
                            class="ui-input-style w-full" data-autosubmit>
                    </div>

                    <div id="recouvrementDateToWrap" class="{{ $period === 'range' ? '' : 'hidden' }}">
                        <label class="block text-sm font-medium text-secondary mb-1">Au</label>
                        <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}"
                            class="ui-input-style w-full" data-autosubmit>
                    </div>

                    <div class="flex items-end">
                        <a href="{{ route('recouvrement.history', ['partner_id' => $selectedPartner->id]) }}" class="btn-secondary w-full text-center">
                            Réinitialiser les filtres
                        </a>
                    </div>
                </div>
            @endif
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
                            <th class="text-center">Détail</th>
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
                                $rowId = 'rch-row-' . $h->id;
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
                                <td class="text-sm">{{ $h->safeTypeLabel() }}</td>
                                <td class="text-sm">{{ $resteAPayer !== null ? number_format((float) $resteAPayer, 0, ',', ' ') . ' FCFA' : '—' }}</td>
                                <td>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $toneClass }}">
                                        {{ $historyService->getStatusLabel($h->status) }}
                                    </span>
                                </td>
                                <td class="text-xs text-secondary max-w-md">{{ \Illuminate\Support\Str::limit($h->reason, 140) }}</td>
                                <td class="text-center">
                                    <button type="button"
                                            class="btn-secondary text-xs px-2 py-1"
                                            onclick="rchToggle('{{ $rowId }}')"
                                            id="rch-btn-{{ $rowId }}">
                                        <i class="fas fa-chevron-down"></i>
                                    </button>
                                </td>
                            </tr>
                            <tr id="{{ $rowId }}" class="hidden">
                                <td colspan="8" class="p-0">
                                    <div class="p-4" style="background: var(--color-bg-subtle, #f9fafb);">
                                        <div class="text-xs font-bold uppercase tracking-wide text-secondary mb-2">
                                            <i class="fas fa-timeline mr-1"></i> Journal complet du cycle
                                        </div>
                                        @if($h->events->isEmpty())
                                            <p class="text-xs text-secondary italic">Aucune vérification intermédiaire enregistrée pour cet événement.</p>
                                        @else
                                            <div class="space-y-2">
                                                @foreach($h->events as $event)
                                                    <div class="flex items-start gap-2 text-xs border-b pb-2" style="border-color: var(--color-border-subtle);">
                                                        <i class="fas {{ $historyService->getEventTypeIcon($event->event_type) }} mt-0.5 text-secondary"></i>
                                                        <div class="flex-1 min-w-0">
                                                            <div class="flex items-baseline justify-between gap-2 flex-wrap">
                                                                <span class="font-semibold">{{ $historyService->getEventTypeLabel($event->event_type) }}</span>
                                                                <span class="text-secondary font-mono">{{ optional($event->occurred_at)->format('d/m/Y H:i:s') }}</span>
                                                            </div>
                                                            <div class="text-secondary mt-0.5">{{ $event->message }}</div>
                                                            <div class="flex gap-2 mt-1 flex-wrap">
                                                                @if($event->speed_at_check !== null)
                                                                    <span class="px-1.5 py-0.5 rounded-full text-[10px]" style="background: var(--color-bg-subtle); border: 1px solid var(--color-border-subtle);">{{ $event->speed_at_check }} km/h</span>
                                                                @endif
                                                                @if(!empty($event->ignition_state))
                                                                    <span class="px-1.5 py-0.5 rounded-full text-[10px]" style="background: var(--color-bg-subtle); border: 1px solid var(--color-border-subtle);">{{ $event->ignition_state }}</span>
                                                                @endif
                                                                @if($event->retry_count !== null)
                                                                    <span class="px-1.5 py-0.5 rounded-full text-[10px]" style="background: var(--color-bg-subtle); border: 1px solid var(--color-border-subtle);">Vérif. #{{ $event->retry_count }}</span>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-secondary py-6">Aucune coupure pour ce partenaire sur cette période.</td>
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

<script>
function rchToggle(rowId) {
    const row = document.getElementById(rowId);
    const btn = document.getElementById('rch-btn-' + rowId);
    if (!row || !btn) return;
    const isHidden = row.classList.contains('hidden');
    row.classList.toggle('hidden', !isHidden);
    btn.querySelector('i').classList.toggle('fa-chevron-down', !isHidden);
    btn.querySelector('i').classList.toggle('fa-chevron-up', isHidden);
}

(function() {
    const form = document.getElementById('recouvrementFiltersForm');
    if (!form) return;

    // Selects / dates : soumission immédiate au changement.
    form.querySelectorAll('[data-autosubmit]').forEach(function(el) {
        el.addEventListener('change', function() {
            form.submit();
        });
    });

    // Recherche texte : soumission automatique après une courte pause de frappe.
    const searchInput = document.getElementById('recouvrementSearchInput');
    if (searchInput) {
        let timer = null;
        searchInput.addEventListener('input', function() {
            clearTimeout(timer);
            timer = setTimeout(function() {
                form.submit();
            }, 600);
        });
    }

    // Bascule d'affichage des champs de date selon la période choisie.
    const periodSelect = document.getElementById('recouvrementPeriodSelect');
    const specificDateWrap = document.getElementById('recouvrementSpecificDateWrap');
    const dateFromWrap = document.getElementById('recouvrementDateFromWrap');
    const dateToWrap = document.getElementById('recouvrementDateToWrap');

    function syncPeriodFields() {
        if (!periodSelect) return;
        const val = periodSelect.value;
        if (specificDateWrap) specificDateWrap.classList.toggle('hidden', val !== 'specific_date');
        if (dateFromWrap) dateFromWrap.classList.toggle('hidden', val !== 'range');
        if (dateToWrap) dateToWrap.classList.toggle('hidden', val !== 'range');
    }

    if (periodSelect) {
        periodSelect.addEventListener('change', syncPeriodFields);
        syncPeriodFields();
    }
})();
</script>
@endsection
