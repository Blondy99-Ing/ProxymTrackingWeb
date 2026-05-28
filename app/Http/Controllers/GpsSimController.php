<?php

namespace App\Http\Controllers;

use App\Models\SimGps;
use App\Services\GpsControlService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class GpsSimController extends Controller
{
    /**
     * Liste des GPS + SIM + Statut moteur/GPS
     */
 public function index(Request $request, GpsControlService $gps): View
{
    $q = trim((string) $request->get('q', ''));

    $items = SimGps::query()
        ->select([
            'id',
            'mac_id',
            'objectid',
            'sim_number',
            'account_name',
            'created_at',
            'updated_at',
        ])
        ->when($q !== '', function ($query) use ($q) {
            $query->where(function ($sub) use ($q) {
                $sub->where('mac_id', 'like', "%{$q}%")
                    ->orWhere('objectid', 'like', "%{$q}%")
                    ->orWhere('sim_number', 'like', "%{$q}%")
                    ->orWhere('account_name', 'like', "%{$q}%");
            });
        })
        ->orderByDesc('id')
        ->paginate(25)
        ->appends(['q' => $q]);

    $macIds = $items->getCollection()
        ->pluck('mac_id')
        ->filter()
        ->map(fn ($v) => strtoupper(trim((string) $v)))
        ->unique()
        ->values();

    $statusByMac = collect();
    $locationByMac = collect();

    if ($macIds->isNotEmpty() && Schema::hasTable('gps_device_status')) {
        $statusByMac = DB::table('gps_device_status')
            ->whereIn('mac_id_gps', $macIds->all())
            ->get()
            ->keyBy(fn ($row) => strtoupper(trim((string) $row->mac_id_gps)));
    }

    if ($macIds->isNotEmpty() && Schema::hasTable('locations')) {
        $latestIds = DB::table('locations')
            ->selectRaw('MAX(id) as max_id')
            ->whereIn('mac_id_gps', $macIds->all())
            ->groupBy('mac_id_gps')
            ->pluck('max_id')
            ->filter()
            ->values()
            ->all();

        if (!empty($latestIds)) {
            $locationByMac = DB::table('locations')
                ->whereIn('id', $latestIds)
                ->get()
                ->keyBy(fn ($row) => strtoupper(trim((string) $row->mac_id_gps)));
        }
    }

    $items->getCollection()->transform(function (SimGps $item) use ($gps, $statusByMac, $locationByMac) {
        $mac = strtoupper(trim((string) $item->mac_id));

        $status = $statusByMac->get($mac);
        $location = $locationByMac->get($mac);

        $engineState = null;
        $engineCut = null;
        $gpsOnline = null;
        $gpsLastSeen = null;

        if ($location && isset($location->status)) {
            $decoded = $gps->decodeEngineStatus((string) $location->status);
            $engineState = $decoded['engineState'] ?? 'UNKNOWN';
            $engineCut = $engineState === 'CUT';
        }

        if ($status) {
            $gpsOnline = is_null($status->is_online) ? null : (bool) $status->is_online;
            $gpsLastSeen = $status->last_seen_at ?? null;
        }

        if (!$gpsLastSeen && $location) {
            $gpsLastSeen = $location->heart_time
                ?? $location->sys_time
                ?? $location->datetime
                ?? null;
        }

        if (is_null($gpsOnline) && $gpsLastSeen) {
            try {
                $gpsOnline = Carbon::parse($gpsLastSeen)->diffInMinutes(now()) <= 10;
            } catch (\Throwable $e) {
                $gpsOnline = null;
            }
        }

        $item->engine_state = $engineState;
        $item->engine_cut = $engineCut;
        $item->gps_online = $gpsOnline;
        $item->gps_last_seen = $gpsLastSeen;

        return $item;
    });

    return view('gps_sim.index', compact('items', 'q'));
}

    /**
     * ✅ Mettre à jour la SIM d’un GPS
     */
    public function updateSim(Request $request, SimGps $simGps): RedirectResponse
    {
        $validated = $request->validate([
            'sim_number' => ['nullable', 'string', 'max:30'],
        ]);

        $sim = trim((string) ($validated['sim_number'] ?? ''));
        $simGps->sim_number = $sim === '' ? null : $sim;
        $simGps->save();

        return back()->with('success', "SIM mise à jour pour {$simGps->mac_id} ✅");
    }

    /**
     * ✅ Sync MULTI-COMPTES (tracking puis mobility)
     * - récupère les GPS du compte
     * - insère uniquement les nouveaux
     * - remplit account_name à l'ajout
     * - backfill account_name uniquement si NULL
     */
public function syncFromAccount(Request $request, GpsControlService $gps): RedirectResponse
{
    @ini_set('max_execution_time', '300');
    @set_time_limit(300);

    $accounts = ['tracking', 'mobility'];

    $summary = [];
    $anyOk = false;

    foreach ($accounts as $account) {
        try {
            $gps->setAccount($account);

            $raw = $gps->getAccountDeviceListRaw();
            $devices = $this->extractDevicesUltraRobust($raw);

            Log::info('[GPS_SIM] Sync RAW', [
                'account' => $account,
                'raw_top_keys' => is_array($raw) ? array_keys($raw) : null,
                'devices_count' => count($devices),
            ]);

            if (count($devices) === 0) {
                $rawLower = is_array($raw) ? array_change_key_case($raw, CASE_LOWER) : [];
                $code = $rawLower['errorcode'] ?? $rawLower['code'] ?? null;
                $desc = $rawLower['errordescribe'] ?? $rawLower['msg'] ?? $rawLower['message'] ?? null;

                $msg = "{$account}: aucun GPS récupéré";
                if ($code !== null) {
                    $msg .= " (code={$code})";
                }
                if (!empty($desc)) {
                    $msg .= " - {$desc}";
                }

                $summary[] = "❌ {$msg}";
                continue;
            }

            $now = now();
            $rowsByMac = [];

            foreach ($devices as $d) {
                if (!is_array($d)) {
                    continue;
                }

                $dLower = array_change_key_case($d, CASE_LOWER);

                $mac = trim((string) ($dLower['macid'] ?? $dLower['mac_id'] ?? ''));
                if ($mac === '') {
                    continue;
                }

                $rowsByMac[$mac] = [
                    'mac_id' => $mac,
                    'objectid' => $dLower['objectid'] ?? null,
                    'account_name' => $account,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (count($rowsByMac) === 0) {
                $summary[] = "❌ {$account}: provider OK mais aucun macid valide.";
                continue;
            }

            $macIds = array_keys($rowsByMac);

            $existingCount = 0;
            foreach (array_chunk($macIds, 1000) as $macChunk) {
                $existingCount += SimGps::query()
                    ->whereIn('mac_id', $macChunk)
                    ->count();
            }

            foreach (array_chunk(array_values($rowsByMac), 500) as $chunk) {
                SimGps::query()->upsert(
                    $chunk,
                    ['mac_id'],
                    ['objectid', 'account_name', 'updated_at']
                );
            }

            $newCount = count($macIds) - $existingCount;
            $updatedCount = $existingCount;

            $anyOk = true;

            $summary[] = "✅ {$account}: reçus=" . count($macIds)
                . " | nouveaux={$newCount}"
                . " | mis_a_jour={$updatedCount}";

        } catch (\Throwable $e) {
            Log::error('[GPS_SIM] Erreur sync', [
                'account' => $account,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            $summary[] = "❌ {$account}: erreur - " . $e->getMessage();
        }
    }

    if (!$anyOk) {
        return back()->with('error', "Sync échoué. " . implode(" | ", $summary));
    }

    return back()->with('success', "Sync terminé ✅ | " . implode(" | ", $summary));
}

    /**
     * Ultra-robust extractor (inchangé)
     */
    private function extractDevicesUltraRobust($raw): array
    {
        if (!is_array($raw)) return [];

        $rawLower = array_change_key_case($raw, CASE_LOWER);

        $candidate = null;
        foreach (['rows', 'data', 'result', 'list', 'devices'] as $k) {
            if (isset($rawLower[$k]) && is_array($rawLower[$k])) {
                $candidate = $rawLower[$k];
                break;
            }
        }
        if ($candidate === null) $candidate = $raw;

        if (is_array($candidate)) {
            $candLower = array_change_key_case($candidate, CASE_LOWER);
            if (isset($candLower['rows']) && is_array($candLower['rows'])) $candidate = $candLower['rows'];
            if (isset($candLower['data']) && is_array($candLower['data'])) $candidate = $candLower['data'];
        }

        $out = [];

        // key/records
        if (is_array($candidate)
            && isset($candidate['key'], $candidate['records'])
            && is_array($candidate['key'])
            && is_array($candidate['records'])
        ) {
            foreach ($candidate['records'] as $row) {
                if (!is_array($row)) continue;

                $item = [];
                foreach ($candidate['key'] as $field => $idx) {
                    $item[$field] = $row[$idx] ?? null;
                }

                $itemLower = array_change_key_case($item, CASE_LOWER);
                if (!empty($itemLower['macid'])) $out[] = $item;
            }
            return $out;
        }

        // liste directe
        if (is_array($candidate)) {
            foreach ($candidate as $v) {
                if (!is_array($v)) continue;
                $vLower = array_change_key_case($v, CASE_LOWER);
                if (!empty($vLower['macid']) || !empty($vLower['objectid'])) $out[] = $v;
            }
        }

        return $out;
    }
}
