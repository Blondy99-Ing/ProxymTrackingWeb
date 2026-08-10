<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Historique complet des décisions de coupure lease.
 * Table partagée avec PartenaireTrackingWeb (même DB `tracking`) — pas de migration ici.
 *
 * Cette table est l'audit métier : elle doit dire qui/quoi a déclenché, quelle
 * règle spécifique a autorisé, pourquoi la coupure a été planifiée, annulée,
 * envoyée ou confirmée.
 */
class LeaseCutoffHistory extends Model
{
    use HasFactory;

    protected $table = 'lease_cutoff_histories';

    protected $fillable = [
        'partner_id',
        'vehicle_id',
        'contract_id',
        'lease_id',
        'lease_date_echeance',
        'contract_link_id',
        'parent_contract_id',
        'type_contrat_id',
        'type_contrat_label',
        'contract_kind',
        'trigger_label',
        'trigger_payload',
        'contract_rule_id',
        'scheduled_for',
        'detected_at',
        'cutoff_requested_at',
        'cutoff_executed_at',
        'status',
        'reason',
        'forgiven_by_user_id',
        'forgiven_by_name',
        'forgiven_at',
        'speed_at_check',
        'ignition_state',
        'payment_status_snapshot',
        'command_response',
        'notes',
    ];

    protected $casts = [
        'partner_id' => 'integer',
        'vehicle_id' => 'integer',
        'contract_id' => 'integer',
        'lease_id' => 'integer',
        'lease_date_echeance' => 'date',
        'contract_link_id' => 'integer',
        'parent_contract_id' => 'integer',
        'type_contrat_id' => 'integer',
        'trigger_payload' => 'array',
        'contract_rule_id' => 'integer',
        'scheduled_for' => 'datetime',
        'detected_at' => 'datetime',
        'cutoff_requested_at' => 'datetime',
        'cutoff_executed_at' => 'datetime',
        'forgiven_at' => 'datetime',
        'speed_at_check' => 'decimal:2',
        'payment_status_snapshot' => 'array',
        'command_response' => 'array',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'partner_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Voiture::class, 'vehicle_id');
    }

    /** Règle spécifique ayant autorisé la décision. */
    public function contractRule(): BelongsTo
    {
        return $this->belongsTo(LeaseCutoffContractRule::class, 'contract_rule_id');
    }

    public function contractLink(): BelongsTo
    {
        return $this->belongsTo(LeaseContractLink::class, 'contract_link_id');
    }

    /** Journal chronologique complet du cycle (jamais écrasé, contrairement à reason/notes ci-dessus). */
    public function events(): HasMany
    {
        return $this->hasMany(LeaseCutoffEvent::class, 'history_id')->orderBy('occurred_at');
    }

    /**
     * Libellé métier lisible, jamais technique ("Type #19"...). Le champ
     * type_contrat_label de cette ligne d'historique est souvent alimenté
     * avec un placeholder technique au moment de la planification ; le vrai
     * libellé se trouve presque toujours dans le snapshot du contrat lié.
     */
    public function safeTypeLabel(): string
    {
        $own = trim((string) $this->type_contrat_label);

        if ($own !== '' && ! LeaseContractLink::labelLooksTechnical($own)) {
            return $own;
        }

        if ($this->contractLink) {
            return $this->contractLink->safeTypeLabel();
        }

        return $this->contract_kind === 'MAIN' ? 'Contrat principal' : 'Sous-contrat';
    }
}
