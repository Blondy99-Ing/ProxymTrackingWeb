@extends('layouts.app')

@section('title', 'Alertes traitées')

@push('styles')
<style>
    .processed-alerts-page {
        display: flex;
        flex-direction: column;
        gap: 1rem;
        padding: 1.25rem;
    }

    .processed-card {
        background: var(--color-card, #ffffff);
        border: 1px solid var(--color-border-subtle, #e5e7eb);
        border-radius: 18px;
        box-shadow: var(--shadow-sm, 0 1px 3px rgba(15, 23, 42, .08));
        overflow: hidden;
    }

    .processed-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 1rem;
        padding: 1.2rem 1.4rem;
        background: linear-gradient(135deg, rgba(245, 130, 32, .08), transparent 62%);
        border-bottom: 1px solid var(--color-border-subtle, #e5e7eb);
    }

    .processed-title h1 {
        margin: 0;
        font-size: 1.35rem;
        font-weight: 800;
        color: var(--color-text, #111827);
    }

    .processed-title p {
        margin: .25rem 0 0;
        color: var(--color-secondary-text, #6b7280);
        font-size: .85rem;
    }

    .processed-actions {
        display: flex;
        gap: .5rem;
        flex-wrap: wrap;
        justify-content: flex-end;
    }

    .processed-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .45rem;
        border: 1px solid var(--color-border-subtle, #e5e7eb);
        border-radius: 12px;
        padding: .65rem .9rem;
        background: var(--color-card, #ffffff);
        color: var(--color-text, #111827);
        text-decoration: none;
        font-weight: 800;
        font-size: .82rem;
        cursor: pointer;
        transition: border-color .15s, color .15s, background .15s, transform .1s;
    }

    .processed-btn:hover {
        border-color: var(--color-primary, #f58220);
        color: var(--color-primary, #f58220);
        transform: translateY(-1px);
    }

    .processed-btn.primary {
        background: var(--color-primary, #f58220);
        color: #fff;
        border-color: var(--color-primary, #f58220);
    }

    .processed-btn.primary:hover {
        background: var(--color-primary-hover, #e6751d);
        color: #fff;
    }

    .processed-stats {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: .85rem;
        padding: 1rem 1.4rem;
        background: var(--color-bg, #f9fafb);
        border-bottom: 1px solid var(--color-border-subtle, #e5e7eb);
    }

    .processed-stat {
        background: var(--color-card, #ffffff);
        border: 1px solid var(--color-border-subtle, #e5e7eb);
        border-radius: 16px;
        padding: .9rem 1rem;
    }

    .processed-stat .label {
        color: var(--color-secondary-text, #6b7280);
        font-size: .72rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .06em;
    }

    .processed-stat .value {
        margin-top: .2rem;
        font-size: 1.45rem;
        font-weight: 800;
        color: var(--color-text, #111827);
    }

    .processed-toolbar {
        padding: 1rem 1.4rem;
        background: var(--color-card, #ffffff);
        border-bottom: 1px solid var(--color-border-subtle, #e5e7eb);
    }

    .processed-filters {
        display: grid;
        grid-template-columns: 1.7fr 1fr 1fr .9fr .8fr auto;
        gap: .75rem;
        align-items: end;
    }

    .processed-field label {
        display: block;
        margin-bottom: .32rem;
        color: var(--color-secondary-text, #6b7280);
        font-size: .72rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .05em;
    }

    .processed-field input,
    .processed-field select {
        width: 100%;
        min-height: 42px;
        border: 1px solid var(--color-input-border, #d1d5db);
        background: var(--color-input-bg, #ffffff);
        color: var(--color-text, #111827);
        border-radius: 12px;
        padding: .58rem .75rem;
        outline: none;
        font-size: .86rem;
    }

    .processed-field input:focus,
    .processed-field select:focus {
        border-color: var(--color-primary, #f58220);
        box-shadow: 0 0 0 3px rgba(245, 130, 32, .15);
    }

    .processed-range {
        display: none;
        grid-template-columns: 1fr 1fr;
        gap: .75rem;
        margin-top: .75rem;
    }

    .processed-range.is-visible {
        display: grid;
    }

    .processed-table-wrap {
        width: 100%;
        overflow-x: auto;
    }

    .processed-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 1120px;
    }

    .processed-table th,
    .processed-table td {
        padding: .85rem .95rem;
        border-bottom: 1px solid var(--color-border-subtle, #e5e7eb);
        vertical-align: top;
        text-align: left;
        font-size: .82rem;
    }

    .processed-table th {
        background: var(--color-bg, #f9fafb);
        color: var(--color-secondary-text, #6b7280);
        font-size: .74rem;
        font-weight: 800;
        letter-spacing: .06em;
        text-transform: uppercase;
        white-space: nowrap;
    }

    .processed-main-text {
        font-weight: 800;
        color: var(--color-text, #111827);
    }

    .processed-sub-text {
        margin-top: .15rem;
        color: var(--color-secondary-text, #6b7280);
        font-size: .74rem;
    }

    .processed-badge {
        display: inline-flex;
        align-items: center;
        gap: .35rem;
        border-radius: 999px;
        padding: .25rem .55rem;
        font-size: .72rem;
        font-weight: 800;
        white-space: nowrap;
    }

    .processed-badge.success {
        color: var(--color-success, #047857);
        background: var(--color-success-bg, #d1fae5);
    }

    .processed-badge.warning {
        color: var(--color-warning, #b45309);
        background: var(--color-warning-bg, #fef3c7);
    }

    .processed-badge.info {
        color: var(--color-info, #1d4ed8);
        background: var(--color-info-bg, #dbeafe);
    }

    .processed-comment {
        max-width: 340px;
        line-height: 1.45;
        color: var(--color-text, #111827);
        word-break: break-word;
    }

    .processed-empty {
        padding: 2.5rem 1rem;
        text-align: center;
        color: var(--color-secondary-text, #6b7280);
    }

    .processed-pagination {
        padding: 1rem 1.4rem;
    }

    .processed-summary {
        padding: .75rem 1.4rem;
        color: var(--color-secondary-text, #6b7280);
        font-size: .82rem;
        border-bottom: 1px solid var(--color-border-subtle, #e5e7eb);
        background: var(--color-card, #ffffff);
    }

    @media (max-width: 1180px) {
        .processed-filters {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 720px) {
        .processed-alerts-page {
            padding: .75rem;
        }

        .processed-header {
            flex-direction: column;
        }

        .processed-actions {
            justify-content: flex-start;
        }

        .processed-stats {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            padding: .85rem;
        }

        .processed-filters,
        .processed-range {
            grid-template-columns: 1fr;
        }
    }
</style>
@endpush

@section('content')
<div class="processed-alerts-page">
    <div class="processed-card">
        <div class="processed-header">
            <div class="processed-title">
                <h1>
                    <i class="fas fa-clipboard-check mr-2" style="color: var(--color-primary, #f58220);"></i>
                    Alertes traitées
                </h1>

                <p>
                    Récapitulatif des alertes fermées avec l’agent call center, la date de traitement et le commentaire.
                </p>
            </div>

            <div class="processed-actions">
                <a href="{{ url('/dashboard') }}#alertes" class="processed-btn">
                    <i class="fas fa-bell"></i>
                    Retour dashboard
                </a>

                <a href="{{ route('alerts.processed_report') }}" class="processed-btn">
                    <i class="fas fa-sync-alt"></i>
                    Réinitialiser
                </a>
            </div>
        </div>

        <div class="processed-stats">
            <div class="processed-stat">
                <div class="label">Alertes traitées</div>
                <div class="value">{{ number_format($stats['total'] ?? 0, 0, ',', ' ') }}</div>
            </div>

            <div class="processed-stat">
                <div class="label">Avec commentaire</div>
                <div class="value">{{ number_format($stats['with_comment'] ?? 0, 0, ',', ' ') }}</div>
            </div>

            <div class="processed-stat">
                <div class="label">Agents concernés</div>
                <div class="value">{{ number_format($stats['agents_count'] ?? 0, 0, ',', ' ') }}</div>
            </div>

            <div class="processed-stat">
                <div class="label">Sans agent</div>
                <div class="value">{{ number_format($stats['without_agent'] ?? 0, 0, ',', ' ') }}</div>
            </div>
        </div>

        <div class="processed-toolbar">
            <form method="GET" action="{{ route('alerts.processed_report') }}" id="processedFiltersForm">
                <div class="processed-filters">
                    <div class="processed-field">
                        <label for="q">Recherche</label>
                        <input
                            id="q"
                            name="q"
                            type="search"
                            value="{{ $filters['q'] ?? '' }}"
                            placeholder="Véhicule, chauffeur, agent, message..."
                        >
                    </div>

                    <div class="processed-field">
                        <label for="processed_by">Agent</label>
                        <select id="processed_by" name="processed_by">
                            <option value="all">Tous les agents</option>

                            @foreach(($agents ?? []) as $agent)
                                @php
                                    $agentOptionName = trim(($agent->prenom ?? '') . ' ' . ($agent->nom ?? ''));

                                    if ($agentOptionName === '') {
                                        $agentOptionName = trim(($agent->nom ?? '') . ' ' . ($agent->prenom ?? ''));
                                    }

                                    if ($agentOptionName === '') {
                                        $agentOptionName = $agent->email ?? ('Agent #' . $agent->id);
                                    }
                                @endphp

                                <option value="{{ $agent->id }}" @selected((string)($filters['processed_by'] ?? 'all') === (string)$agent->id)>
                                    {{ $agentOptionName }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="processed-field">
                        <label for="alert_type">Type</label>
                        <select id="alert_type" name="alert_type">
                            <option value="all">Tous les types</option>

                            @foreach(($typeOptions ?? []) as $type)
                                <option value="{{ $type['value'] }}" @selected(($filters['alert_type'] ?? 'all') === $type['value'])>
                                    {{ $type['label'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="processed-field">
                        <label for="quick">Période</label>
                        <select id="quick" name="quick">
                            <option value="today" @selected(($filters['quick'] ?? 'today') === 'today')>
                                Aujourd’hui
                            </option>

                            <option value="yesterday" @selected(($filters['quick'] ?? '') === 'yesterday')>
                                Hier
                            </option>

                            <option value="this_week" @selected(($filters['quick'] ?? '') === 'this_week')>
                                Cette semaine
                            </option>

                            <option value="this_month" @selected(($filters['quick'] ?? '') === 'this_month')>
                                Ce mois
                            </option>

                            <option value="range" @selected(($filters['quick'] ?? '') === 'range')>
                                Période personnalisée
                            </option>

                            <option value="all" @selected(($filters['quick'] ?? '') === 'all')>
                                Tout
                            </option>
                        </select>
                    </div>

                    <div class="processed-field">
                        <label for="per_page">Par page</label>
                        <select id="per_page" name="per_page">
                            @foreach([10, 25, 50, 100] as $size)
                                <option value="{{ $size }}" @selected((int)($filters['per_page'] ?? 25) === $size)>
                                    {{ $size }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="processed-field">
                        <button type="submit" class="processed-btn primary" style="min-height: 42px; width: 100%;">
                            <i class="fas fa-search"></i>
                            Filtrer
                        </button>
                    </div>
                </div>

                <div id="processedRangeFields" class="processed-range {{ ($filters['quick'] ?? '') === 'range' ? 'is-visible' : '' }}">
                    <div class="processed-field">
                        <label for="date_from">Du</label>
                        <input
                            id="date_from"
                            type="date"
                            name="date_from"
                            value="{{ $filters['date_from'] ?? '' }}"
                        >
                    </div>

                    <div class="processed-field">
                        <label for="date_to">Au</label>
                        <input
                            id="date_to"
                            type="date"
                            name="date_to"
                            value="{{ $filters['date_to'] ?? '' }}"
                        >
                    </div>
                </div>
            </form>
        </div>

        <div class="processed-summary">
            @if(isset($alerts) && method_exists($alerts, 'total'))
                Affichage de
                <strong>{{ $alerts->firstItem() ?? 0 }}</strong>
                à
                <strong>{{ $alerts->lastItem() ?? 0 }}</strong>
                sur
                <strong>{{ number_format($alerts->total(), 0, ',', ' ') }}</strong>
                alerte(s) traitée(s).
            @else
                Liste des alertes traitées.
            @endif
        </div>

        <div class="processed-table-wrap">
            <table class="processed-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>{{ $dateColumnLabel ?? 'Date de traitement' }}</th>
                        <th>Date alerte</th>
                        <th>Type</th>
                        <th>Véhicule</th>
                        <th>Chauffeur</th>
                        <th>Agent call center</th>
                        <th>Commentaire / rapport</th>
                        <th>Message alerte</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse(($alerts ?? []) as $alert)
                        @php
                            $voiture = $alert->voiture ?? null;

                            $driver = null;

                            if ($voiture && $voiture->utilisateur) {
                                if (method_exists($voiture->utilisateur, 'count') && $voiture->utilisateur->count() > 0) {
                                    $driver = $voiture->utilisateur->first();
                                } elseif (!method_exists($voiture->utilisateur, 'count')) {
                                    $driver = $voiture->utilisateur;
                                }
                            }

                            $driverName = '';

                            if ($driver) {
                                $driverName = trim(($driver->prenom ?? '') . ' ' . ($driver->nom ?? ''));

                                if ($driverName === '') {
                                    $driverName = trim(($driver->nom ?? '') . ' ' . ($driver->prenom ?? ''));
                                }

                                if ($driverName === '') {
                                    $driverName = $driver->phone ?? '';
                                }
                            }

                            $agent = $alert->processedBy ?? null;

                            $agentName = '';

                            if ($agent) {
                                $agentName = trim(($agent->prenom ?? '') . ' ' . ($agent->nom ?? ''));

                                if ($agentName === '') {
                                    $agentName = trim(($agent->nom ?? '') . ' ' . ($agent->prenom ?? ''));
                                }

                                if ($agentName === '') {
                                    $agentName = $agent->email ?? ('Agent #' . $agent->id);
                                }
                            }

                            $processedAt = $alert->processed_at ?? $alert->updated_at ?? null;
                            $alertedAt = $alert->alerted_at ?? $alert->created_at ?? null;
                            $typeRaw = $alert->alert_type ?: 'unknown';

                            try {
                                $processedDate = $processedAt ? \Carbon\Carbon::parse($processedAt)->format('d/m/Y') : '—';
                                $processedHour = $processedAt ? \Carbon\Carbon::parse($processedAt)->format('H:i:s') : '';
                            } catch (\Throwable $e) {
                                $processedDate = '—';
                                $processedHour = '';
                            }

                            try {
                                $alertedDate = $alertedAt ? \Carbon\Carbon::parse($alertedAt)->format('d/m/Y') : '—';
                                $alertedHour = $alertedAt ? \Carbon\Carbon::parse($alertedAt)->format('H:i:s') : '';
                            } catch (\Throwable $e) {
                                $alertedDate = '—';
                                $alertedHour = '';
                            }

                            $vehicleBrandModel = trim(($voiture->marque ?? '') . ' ' . ($voiture->model ?? ''));

                            if ($vehicleBrandModel === '') {
                                $vehicleBrandModel = 'Véhicule non renseigné';
                            }
                        @endphp

                        <tr>
                            <td>
                                <span class="processed-badge success">
                                    <i class="fas fa-check-circle"></i>
                                    #{{ $alert->id }}
                                </span>
                            </td>

                            <td>
                                <div class="processed-main-text">
                                    {{ $processedDate }}
                                </div>

                                <div class="processed-sub-text">
                                    {{ $processedHour }}
                                </div>
                            </td>

                            <td>
                                <div class="processed-main-text">
                                    {{ $alertedDate }}
                                </div>

                                <div class="processed-sub-text">
                                    {{ $alertedHour }}
                                </div>
                            </td>

                            <td>
                                <span class="processed-badge info">
                                    <i class="fas fa-tag"></i>
                                    {{ ucfirst(str_replace('_', ' ', $typeRaw)) }}
                                </span>
                            </td>

                            <td>
                                <div class="processed-main-text">
                                    {{ $voiture->immatriculation ?? '—' }}
                                </div>

                                <div class="processed-sub-text">
                                    {{ $vehicleBrandModel }}

                                    @if($voiture && !empty($voiture->mac_id_gps))
                                        <span class="mx-1">•</span>
                                        <span class="font-mono">{{ $voiture->mac_id_gps }}</span>
                                    @endif
                                </div>
                            </td>

                            <td>
                                <div class="processed-main-text">
                                    {{ $driverName !== '' ? $driverName : 'Non assigné' }}
                                </div>

                                <div class="processed-sub-text">
                                    {{ $driver->phone ?? '—' }}
                                </div>
                            </td>

                            <td>
                                @if($agent)
                                    <div class="processed-main-text">
                                        {{ $agentName }}
                                    </div>

                                    <div class="processed-sub-text">
                                        {{ $agent->email ?? $agent->phone ?? '—' }}
                                    </div>
                                @else
                                    <span class="processed-badge warning">
                                        <i class="fas fa-user-slash"></i>
                                        Non renseigné
                                    </span>
                                @endif
                            </td>

                            <td>
                                <div class="processed-comment">
                                    {{ $alert->commentaire ?: 'Aucun commentaire saisi.' }}
                                </div>
                            </td>

                            <td>
                                <div class="processed-comment">
                                    {{ $alert->message ?: '—' }}
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9">
                                <div class="processed-empty">
                                    <i class="fas fa-inbox text-2xl mb-2" style="color: var(--color-primary, #f58220);"></i>

                                    <div style="font-weight: 800;">
                                        Aucune alerte traitée trouvée pour ces filtres.
                                    </div>

                                    <div style="font-size: .85rem; margin-top: .25rem;">
                                        Change la période ou sélectionne “Tout”.
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if(isset($alerts) && method_exists($alerts, 'links'))
            <div class="processed-pagination">
                {{ $alerts->links() }}
            </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const quickSelect = document.getElementById('quick');
        const rangeFields = document.getElementById('processedRangeFields');
        const perPageSelect = document.getElementById('per_page');
        const form = document.getElementById('processedFiltersForm');

        function syncRangeVisibility() {
            if (!quickSelect || !rangeFields) {
                return;
            }

            if (quickSelect.value === 'range') {
                rangeFields.classList.add('is-visible');
            } else {
                rangeFields.classList.remove('is-visible');
            }
        }

        if (quickSelect) {
            quickSelect.addEventListener('change', syncRangeVisibility);
        }

        if (perPageSelect && form) {
            perPageSelect.addEventListener('change', function () {
                form.submit();
            });
        }

        syncRangeVisibility();
    });
</script>
@endpush