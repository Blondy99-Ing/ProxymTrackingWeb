<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Modèle LeaseContractLink (partagé avec PartenaireTrackingWeb via la même base
 * de données `tracking` — ce modèle ne crée aucune migration, la table existe déjà).
 *
 * Rôle : relier les contrats/sous-contrats Recouvrement aux véhicules Tracking.
 */
class LeaseContractLink extends Model
{
    public const KIND_MAIN = 'MAIN';
    public const KIND_SUB = 'SUB';

    protected $table = 'lease_contract_links';

    protected $fillable = [
        'partner_id',
        'vehicle_id',
        'driver_id',
        'recouvrement_driver_id',
        'source_contract_id',
        'source_parent_contract_id',
        'contract_kind',
        'type_contrat_id',
        'type_contrat_label',
        'immatriculation',
        'vin',
        'status',
        'last_payment_status',
        'last_snapshot',
        'last_payload',
        'last_synced_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'partner_id' => 'integer',
        'vehicle_id' => 'integer',
        'driver_id' => 'integer',
        'recouvrement_driver_id' => 'integer',
        'source_contract_id' => 'integer',
        'source_parent_contract_id' => 'integer',
        'type_contrat_id' => 'integer',
        'last_snapshot' => 'array',
        'last_payload' => 'array',
        'last_synced_at' => 'datetime',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'partner_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Voiture::class, 'vehicle_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function parentContract(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_parent_contract_id', 'source_contract_id')
            ->whereColumn('lease_contract_links.partner_id', 'lease_contract_links.partner_id');
    }

    public function subContracts(): HasMany
    {
        return $this->hasMany(self::class, 'source_parent_contract_id', 'source_contract_id')
            ->where('contract_kind', self::KIND_SUB)
            ->where('status', '!=', 'DELETED');
    }

    public function cutoffRule(): HasOne
    {
        return $this->hasOne(LeaseCutoffContractRule::class, 'contract_link_id');
    }

    public function activeCutoffRule(): HasOne
    {
        return $this->hasOne(LeaseCutoffContractRule::class, 'contract_link_id')
            ->where('is_enabled', true);
    }

    public function isMainContract(): bool
    {
        return $this->contract_kind === self::KIND_MAIN;
    }

    public function isSubContract(): bool
    {
        return $this->contract_kind === self::KIND_SUB;
    }

    public function displayTypeLabel(): string
    {
        return trim((string) $this->type_contrat_label) !== ''
            ? trim((string) $this->type_contrat_label)
            : 'Contrat #' . $this->source_contract_id;
    }

    /**
     * Libellé métier lisible, jamais technique ("Type #19", "Contrat #40"...).
     *
     * `type_contrat_label` est souvent alimenté avec un placeholder technique
     * ("Type #19") plutôt que le vrai nom ("Moto Pro", "Téléphone Pro"). Le
     * vrai libellé est en revanche presque toujours présent dans last_snapshot
     * (copie complète du contrat Recouvrement au moment de la dernière sync).
     */
    public function safeTypeLabel(): string
    {
        $candidates = [
            data_get($this->last_snapshot, 'type_contrat_libelle'),
            data_get($this->last_snapshot, 'type_contrat_label'),
            data_get($this->last_snapshot, 'type_contrat.libelle'),
            data_get($this->last_snapshot, 'type_contrat.label'),
            $this->type_contrat_label,
        ];

        foreach ($candidates as $candidate) {
            $label = trim((string) $candidate);

            if (! self::labelLooksTechnical($label)) {
                return $label;
            }
        }

        return $this->contract_kind === self::KIND_MAIN ? 'Contrat principal' : 'Sous-contrat';
    }

    public static function labelLooksTechnical(?string $label): bool
    {
        $label = trim((string) $label);

        if ($label === '') {
            return true;
        }

        return (bool) preg_match('/^(type|contrat|sous-contrat)\s*#?\d+$/i', $label)
            || (bool) preg_match('/^#\d+$/', $label)
            || (bool) preg_match('/^\d+$/', $label)
            || (bool) preg_match('/^CTR[-_ ]?\d+$/i', $label)
            || (bool) preg_match('/^parent\s*#?\d+$/i', $label);
    }
}
