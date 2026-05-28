<?php

namespace App\Http\Controllers\Alert;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\Employe;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class AlertController extends Controller
{
    /**
     * Types de base qu'on veut voir dans les petites cartes.
     * Si un nouveau type apparaît, il sera aussi compté dynamiquement.
     */
    private array $statsTypes = [
        'stolen',
        'low_battery',
        'geofence',
        'safe_zone',
        'speed',
        'offline',
        'time_zone',
        'engine_on',
        'engine_off',
        'other',
        'unknown',
    ];

    /**
     * GET /alerts
     * JSON only
     * Interne = on montre tous les types d'alertes non vides
     */
    public function index(Request $request)
    {
        $tz = 'Africa/Douala';

        $query = Alert::query()
            ->with(['voiture.utilisateur', 'processedBy'])
            ->whereNotNull('alert_type')
            ->where('alert_type', '!=', '');

        $this->applyFilters($query, $request, $tz);

        $stats = $this->computeStats(clone $query);

        $perPage = (int) $request->query('per_page', 50);
        $perPage = min(max($perPage, 1), 200);

        $alerts = $query
            ->orderByDesc('alerted_at')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data'   => collect($alerts->items())->map(fn (Alert $a) => $this->formatAlert($a))->values(),
            'meta'   => [
                'current_page' => $alerts->currentPage(),
                'total'        => $alerts->total(),
                'last_page'    => $alerts->lastPage(),
            ],
            'stats'  => $stats,
        ]);
    }

    /**
     * PATCH /alerts/{id}/processed
     */
public function markAsProcessed(Request $request, $id)
{
    $data = $request->validate([
        'commentaire' => ['nullable', 'string', 'max:2000'],
    ]);

    $alert = Alert::with(['voiture.utilisateur', 'processedBy'])->findOrFail($id);

    $alert->processed = true;
    $alert->processed_by = Auth::id();
    $alert->commentaire = $data['commentaire'] ?? null;

    // Date réelle du traitement.
    // Sécurité : le code ne casse pas même si la migration n'est pas encore passée.
    if (Schema::hasColumn('alerts', 'processed_at') && empty($alert->processed_at)) {
        $alert->processed_at = now('Africa/Douala');
    }

    $alert->save();

    $alert->load(['voiture.utilisateur', 'processedBy']);

    $processedByName = $alert->processedBy
        ? trim(($alert->processedBy->prenom ?? '') . ' ' . ($alert->processedBy->nom ?? ''))
        : null;

    return response()->json([
        'status'  => 'success',
        'message' => 'Alerte marquée comme traitée',
        'data'    => array_merge(
            $this->formatAlert($alert),
            [
                'is_processed'      => true,
                'processed_by'      => $alert->processed_by,
                'commentaire'       => $alert->commentaire,
                'processed_at'      => $this->processedAtForDisplay($alert),
                'processed_by_name' => $processedByName,
            ]
        ),
    ]);
}

   private function applyFilters($query, Request $request, string $tz): void
{
    if ($request->filled('vehicle_id')) {
        $query->where('voiture_id', (int) $request->vehicle_id);
    }

    if ($request->filled('q')) {
        $term = '%' . trim((string) $request->q) . '%';

        $query->where(function ($q) use ($term) {
            $q->where('message', 'like', $term)
              ->orWhere('alert_type', 'like', $term)
              ->orWhereHas('voiture', function ($vq) use ($term) {
                  $vq->where('immatriculation', 'like', $term)
                     ->orWhere('marque', 'like', $term)
                     ->orWhere('model', 'like', $term);
              })
              ->orWhereHas('voiture.utilisateur', function ($uq) use ($term) {
                  $uq->where('nom', 'like', $term)
                     ->orWhere('prenom', 'like', $term)
                     ->orWhere('phone', 'like', $term);
              });
        });
    }

    if ($request->filled('alert_type') && $request->alert_type !== 'all') {
        $requestedType = $this->normalizeType($request->alert_type);

        match ($requestedType) {
            'speed' => $query->whereIn('alert_type', ['speed', 'overspeed', 'speeding']),

            'geofence' => $query->whereIn('alert_type', [
                'geofence', 'geo_fence', 'geofence_enter', 'geofence_exit', 'geofence_breach'
            ]),

            'safe_zone' => $query->whereIn('alert_type', [
                'safe_zone', 'safezone', 'safe-zone'
            ]),

            'low_battery' => $query->whereIn('alert_type', [
                'low_battery', 'battery_low', 'lowbattery'
            ]),

            'time_zone' => $query->whereIn('alert_type', [
                'time_zone', 'timezone', 'time-zone'
            ]),

            'offline' => $query->whereIn('alert_type', [
                'offline', 'unauthorized'
            ]),

            default => $query->where('alert_type', $requestedType),
        };
    }

    $quick = $request->query('quick', $request->query('date_quick', 'today'));
    $now = now($tz);

    $from = null;
    $to = null;

    switch ($quick) {
        case 'today':
            $from = $now->copy()->startOfDay();
            $to   = $now->copy()->endOfDay();
            break;

        case 'yesterday':
            $from = $now->copy()->subDay()->startOfDay();
            $to   = $now->copy()->subDay()->endOfDay();
            break;

        case 'this_week':
            $from = $now->copy()->startOfWeek();
            $to   = $now->copy()->endOfWeek();
            break;

        case 'this_month':
            $from = $now->copy()->startOfMonth();
            $to   = $now->copy()->endOfMonth();
            break;

        case 'this_year':
            $from = $now->copy()->startOfYear();
            $to   = $now->copy()->endOfYear();
            break;

        case 'range':
            if ($request->filled('date_from') || $request->filled('date_to')) {
                $fromDate = $request->input('date_from') ?: $request->input('date_to');
                $toDate   = $request->input('date_to') ?: $request->input('date_from');

                $from = Carbon::parse($fromDate, $tz)->startOfDay();
                $to   = Carbon::parse($toDate, $tz)->endOfDay();
            }
            break;

        default:
            $from = $now->copy()->startOfDay();
            $to   = $now->copy()->endOfDay();
            break;
    }

    if ($from && $to) {
        $query->where(function ($q) use ($from, $to) {
            $q->whereBetween('alerted_at', [$from, $to])
              ->orWhere(function ($qq) use ($from, $to) {
                  $qq->whereNull('alerted_at')
                     ->whereBetween('created_at', [$from, $to]);
              });
        });
    }

    if ($request->filled('hour_from') || $request->filled('hour_to')) {
        $hourFrom = $request->input('hour_from');
        $hourTo   = $request->input('hour_to');

        $columnExpr = "COALESCE(alerted_at, created_at)";

        if ($hourFrom && $hourTo) {
            if ($hourFrom <= $hourTo) {
                $query->whereRaw("TIME($columnExpr) >= ? AND TIME($columnExpr) <= ?", [$hourFrom, $hourTo]);
            } else {
                $query->where(function ($q) use ($columnExpr, $hourFrom, $hourTo) {
                    $q->whereRaw("TIME($columnExpr) >= ?", [$hourFrom])
                      ->orWhereRaw("TIME($columnExpr) <= ?", [$hourTo]);
                });
            }
        } elseif ($hourFrom) {
            $query->whereRaw("TIME($columnExpr) >= ?", [$hourFrom]);
        } elseif ($hourTo) {
            $query->whereRaw("TIME($columnExpr) <= ?", [$hourTo]);
        }
    }
}



private function applyAlertTypeFilter($query, string $rawType): void
{
    $requestedType = $this->normalizeType($rawType);

    match ($requestedType) {
        'speed' => $query->whereIn('alert_type', [
            'speed',
            'overspeed',
            'speeding',
        ]),

        'geofence' => $query->whereIn('alert_type', [
            'geofence',
            'geo_fence',
            'geofence_enter',
            'geofence_exit',
            'geofence_breach',
        ]),

        'safe_zone' => $query->whereIn('alert_type', [
            'safe_zone',
            'safezone',
            'safe-zone',
        ]),

        'low_battery' => $query->whereIn('alert_type', [
            'low_battery',
            'battery_low',
            'lowbattery',
        ]),

        'time_zone' => $query->whereIn('alert_type', [
            'time_zone',
            'timezone',
            'time-zone',
        ]),

        'offline' => $query->whereIn('alert_type', [
            'offline',
            'unauthorized',
        ]),

        default => $query->where('alert_type', $requestedType),
    };
}

    private function computeStats($query): array
    {
        $rows = $query->get(['alert_type']);

        $byType = array_fill_keys($this->statsTypes, 0);

        foreach ($rows as $row) {
            $type = $this->normalizeType($row->alert_type);

            if (!array_key_exists($type, $byType)) {
                $byType[$type] = 0;
            }

            $byType[$type]++;
        }

        return ['by_type' => $byType];
    }

    private function formatAlert(Alert $a): array
    {
        $voiture = $a->voiture;

        $user = null;
        $phone = null;
        $fullName = 'Non assigné';

        if ($voiture && $voiture->utilisateur && $voiture->utilisateur->count() > 0) {
            $user = $voiture->utilisateur->first();
            $fullName = trim(($user->nom ?? '') . ' ' . ($user->prenom ?? ''));
            if ($fullName === '') {
                $fullName = trim(($user->prenom ?? '') . ' ' . ($user->nom ?? ''));
            }
            if ($fullName === '') {
                $fullName = $user->phone ?? 'Non assigné';
            }
            $phone = $user->phone ?? null;
        }

        $type = $this->normalizeType($a->alert_type ?? $a->type);

        return [
            'id'           => (int) $a->id,
            'type'         => $type,
            'type_label'   => $this->typeLabel($type),
            'message'      => $a->message,
            'is_read'      => (bool) ($a->read ?? false),
            'is_processed' => (bool) ($a->processed ?? false),
            'created_at'   => ($a->alerted_at ?? $a->created_at)
                ? Carbon::parse($a->alerted_at ?? $a->created_at)->format('d/m/Y H:i:s')
                : '—',

            'vehicle' => [
                'id'    => $a->voiture_id,
                'label' => $voiture
                    ? trim(($voiture->immatriculation ?? '—') . ' (' . ($voiture->marque ?? 'Véhicule') . ')')
                    : '—',
            ],

            'driver'      => $fullName,
            'location'    => $a->location ?? $a->message,
            'description' => $a->message,
            'lat'         => $a->lat ?? null,
            'lng'         => $a->lng ?? null,
            'speed'       => $a->speed ?? null,
            'raw_type'    => $a->alert_type,
            'processed_by' => $a->processed_by,
            'processed_at' => $this->processedAtForDisplay($a),
            'commentaire'  => $a->commentaire ?? null,

            'processed_by_agent' => $a->processedBy ? [
                'id' => $a->processedBy->id,
                'nom' => $a->processedBy->nom,
                'prenom' => $a->processedBy->prenom,
                'full_name' => trim(($a->processedBy->prenom ?? '') . ' ' . ($a->processedBy->nom ?? '')),
                'phone' => $a->processedBy->phone,
                'email' => $a->processedBy->email,
            ] : null,

            'user' => [
                'id' => $user?->id,
                'nom' => $user?->nom,
                'prenom' => $user?->prenom,
                'full_name' => $fullName,
                'phone' => $phone,
                'call_url' => $phone ? ('tel:' . preg_replace('/\s+/', '', $phone)) : null,
            ],
        ];
    }

    private function normalizeType(?string $type): string
    {
        $type = strtolower(trim((string) $type));

        return match ($type) {
            'overspeed', 'speeding' => 'speed',

            'geo_fence',
            'geofence_enter',
            'geofence_exit',
            'geofence_breach' => 'geofence',

            'safezone',
            'safe-zone' => 'safe_zone',

            'battery_low',
            'lowbattery' => 'low_battery',

            'timezone',
            'time-zone' => 'time_zone',

            'unauthorized' => 'offline',

            '' => 'unknown',

            default => $type,
        };
    }

    private function typeLabel(string $type): string
    {
        return match ($type) {
            'stolen'      => 'Vol',
            'low_battery' => 'Batterie faible',
            'geofence'    => 'Géofence',
            'safe_zone'   => 'Zone sûre',
            'speed'       => 'Survitesse',
            'offline'     => 'Hors ligne',
            'time_zone'   => 'Time zone',
            'engine_on'   => 'Moteur ON',
            'engine_off'  => 'Moteur OFF',
            'other'       => 'Autre',
            default       => ucfirst(str_replace('_', ' ', $type)),
        };
    }



    //rapport de traitement d'une alerte
    public function processedReport(Request $request)
{
    $tz = 'Africa/Douala';

    $processedDateExpression = Schema::hasColumn('alerts', 'processed_at')
        ? 'COALESCE(processed_at, updated_at)'
        : 'updated_at';

    $query = Alert::query()
        ->with(['voiture.utilisateur', 'processedBy'])
        ->where('processed', true);

    if ($request->filled('processed_by') && $request->processed_by !== 'all') {
        $query->where('processed_by', (int) $request->processed_by);
    }

    if ($request->filled('alert_type') && $request->alert_type !== 'all') {
        $this->applyAlertTypeFilter($query, (string) $request->alert_type);
    }

    if ($request->filled('q')) {
        $term = '%' . trim((string) $request->q) . '%';

        $query->where(function ($q) use ($term) {
            $q->where('message', 'like', $term)
                ->orWhere('alert_type', 'like', $term)
                ->orWhereHas('voiture', function ($vq) use ($term) {
                    $vq->where('immatriculation', 'like', $term)
                        ->orWhere('marque', 'like', $term)
                        ->orWhere('model', 'like', $term)
                        ->orWhere('mac_id_gps', 'like', $term);
                })
                ->orWhereHas('voiture.utilisateur', function ($uq) use ($term) {
                    $uq->where('nom', 'like', $term)
                        ->orWhere('prenom', 'like', $term)
                        ->orWhere('phone', 'like', $term);
                })
                ->orWhereHas('processedBy', function ($eq) use ($term) {
                    $eq->where('nom', 'like', $term)
                        ->orWhere('prenom', 'like', $term)
                        ->orWhere('phone', 'like', $term)
                        ->orWhere('email', 'like', $term);
                });
        });
    }

    $quick = $request->query('quick', 'today');

    [$from, $to] = $this->resolveReportDateRange($request, $quick, $tz);

    if ($from && $to) {
        $query->whereRaw("{$processedDateExpression} BETWEEN ? AND ?", [
            $from->toDateTimeString(),
            $to->toDateTimeString(),
        ]);
    }

    $statsQuery = clone $query;

    $perPage = (int) $request->query('per_page', 25);
    $perPage = min(max($perPage, 10), 100);

    $alerts = $query
        ->orderByRaw("{$processedDateExpression} DESC")
        ->orderByDesc('id')
        ->paginate($perPage)
        ->withQueryString();

    $agents = Employe::query()
        ->whereIn('id', Alert::query()
            ->where('processed', true)
            ->whereNotNull('processed_by')
            ->select('processed_by')
            ->distinct()
        )
        ->orderBy('nom')
        ->orderBy('prenom')
        ->get(['id', 'nom', 'prenom', 'phone', 'email']);

    $typeOptions = Alert::query()
        ->where('processed', true)
        ->whereNotNull('alert_type')
        ->where('alert_type', '!=', '')
        ->select('alert_type')
        ->distinct()
        ->orderBy('alert_type')
        ->pluck('alert_type')
        ->map(function ($rawType) {
            $type = $this->normalizeType($rawType);

            return [
                'value' => $type,
                'label' => $this->typeLabel($type),
            ];
        })
        ->unique('value')
        ->values();

    $stats = [
        'total' => (clone $statsQuery)->count(),
        'with_comment' => (clone $statsQuery)
            ->whereNotNull('commentaire')
            ->where('commentaire', '!=', '')
            ->count(),
        'without_agent' => (clone $statsQuery)
            ->whereNull('processed_by')
            ->count(),
        'agents_count' => (clone $statsQuery)
            ->whereNotNull('processed_by')
            ->distinct('processed_by')
            ->count('processed_by'),
    ];

    return view('alerts.processed-report', [
        'alerts' => $alerts,
        'agents' => $agents,
        'typeOptions' => $typeOptions,
        'stats' => $stats,
        'filters' => [
            'q' => $request->query('q'),
            'processed_by' => $request->query('processed_by', 'all'),
            'alert_type' => $request->query('alert_type', 'all'),
            'quick' => $quick,
            'date_from' => $request->query('date_from'),
            'date_to' => $request->query('date_to'),
            'per_page' => $perPage,
        ],
        'dateColumnLabel' => Schema::hasColumn('alerts', 'processed_at')
            ? 'Date de traitement'
            : 'Date de modification utilisée provisoirement',
    ]);
}

private function resolveReportDateRange(Request $request, string $quick, string $tz): array
{
    $now = now($tz);

    return match ($quick) {
        'all' => [null, null],

        'yesterday' => [
            $now->copy()->subDay()->startOfDay(),
            $now->copy()->subDay()->endOfDay(),
        ],

        'this_week' => [
            $now->copy()->startOfWeek(),
            $now->copy()->endOfWeek(),
        ],

        'this_month' => [
            $now->copy()->startOfMonth(),
            $now->copy()->endOfMonth(),
        ],

        'range' => $this->resolveCustomReportRange($request, $tz),

        default => [
            $now->copy()->startOfDay(),
            $now->copy()->endOfDay(),
        ],
    };
}

private function resolveCustomReportRange(Request $request, string $tz): array
{
    if (!$request->filled('date_from') && !$request->filled('date_to')) {
        return [null, null];
    }

    $fromDate = $request->input('date_from') ?: $request->input('date_to');
    $toDate = $request->input('date_to') ?: $request->input('date_from');

    return [
        Carbon::parse($fromDate, $tz)->startOfDay(),
        Carbon::parse($toDate, $tz)->endOfDay(),
    ];
}

private function processedAtForDisplay(Alert $alert): ?string
{
    $processedAt = $alert->processed_at ?? $alert->updated_at;

    return $processedAt
        ? Carbon::parse($processedAt)->format('d/m/Y H:i:s')
        : null;
}


}