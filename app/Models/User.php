<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

use App\Models\AssociationChauffeurVoiturePartner;
use App\Models\HistoriqueAssociationChauffeurVoiturePartner;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public const PARTNER_TYPE_SIMPLE = 'SIMPLE_PARTNER';
    public const PARTNER_TYPE_LEASE = 'LEASE_PARTNER';

    public const KEYCLOAK_SYNC_PENDING = 'PENDING';
    public const KEYCLOAK_SYNC_SYNCED = 'SYNCED';
    public const KEYCLOAK_SYNC_FAILED = 'FAILED';
    public const KEYCLOAK_SYNC_ARCHIVED = 'ARCHIVED';

    public const RECOUVREMENT_SYNC_PENDING = 'PENDING';
    public const RECOUVREMENT_SYNC_SYNCED = 'SYNCED';
    public const RECOUVREMENT_SYNC_FAILED = 'FAILED';

    protected $fillable = [
        'user_unique_id',
        'nom',
        'prenom',
        'phone',
        'email',
        'ville',
        'quartier',
        'photo',
        'password',
        'role_id',
        'partner_id',
        'created_by',
        'type_partner',
        'keycloak_id',
        'keycloak_username',
        'keycloak_sync_status',
        'keycloak_migrated_at',
        'last_synced_at',
        'recouvrement_driver_id',
        'recouvrement_sync_status',
        'sync_error',
        'is_first_login',
    ];

    protected $appends = ['photo_url'];

    protected $hidden = [
        'password',
        'remember_token',
        'refresh_token',
        'pin_hash',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'keycloak_migrated_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'refresh_token_expires_at' => 'datetime',
            'trip_tracking_enabled' => 'boolean',
            'speed_alerts_enabled' => 'boolean',
            'time_zone_alerts_enabled' => 'boolean',
            'is_first_login' => 'boolean',
            'geofence_alerts_enabled' => 'boolean',
            'safe_zone_alerts_enabled' => 'boolean',
            'battery_alerts_enabled' => 'boolean',
        ];
    }

    /* =========================
     * Helpers (Unicode safe)
     * ========================= */
    protected function toUpper(?string $v): ?string
    {
        $v = is_string($v) ? trim($v) : null;
        if ($v === null || $v === '') return null;
        return mb_strtoupper($v, 'UTF-8');
    }

    protected function toUcFirstLowerRest(?string $v): ?string
    {
        $v = is_string($v) ? trim($v) : null;
        if ($v === null || $v === '') return null;

        $lower = mb_strtolower($v, 'UTF-8');
        $first = mb_substr($lower, 0, 1, 'UTF-8');
        $rest  = mb_substr($lower, 1, null, 'UTF-8');

        return mb_strtoupper($first, 'UTF-8') . $rest;
    }

    /* =========================
     * Mutators (POST/PUT/PATCH)
     * ========================= */
    public function setUserUniqueIdAttribute($value): void
    {
        $this->attributes['user_unique_id'] = $this->toUpper($value);
    }

    public function setNomAttribute($value): void
    {
        $this->attributes['nom'] = $this->toUpper($value);
    }

    public function setPrenomAttribute($value): void
    {
        $this->attributes['prenom'] = $this->toUcFirstLowerRest($value);
    }

    public function setVilleAttribute($value): void
    {
        $this->attributes['ville'] = $this->toUcFirstLowerRest($value);
    }

    public function setQuartierAttribute($value): void
    {
        $this->attributes['quartier'] = $this->toUcFirstLowerRest($value);
    }

    /* =========================
     * Accessors (GET/JSON output)
     * => corrige même si la DB est "sale"
     * ========================= */
    public function getUserUniqueIdAttribute($value): ?string
    {
        return $this->toUpper($value);
    }

    public function getNomAttribute($value): ?string
    {
        return $this->toUpper($value);
    }

    public function getPrenomAttribute($value): ?string
    {
        return $this->toUcFirstLowerRest($value);
    }

    public function getVilleAttribute($value): ?string
    {
        return $this->toUcFirstLowerRest($value);
    }

    public function getQuartierAttribute($value): ?string
    {
        return $this->toUcFirstLowerRest($value);
    }

    /* =========================
     * Métier partenaire actuel
     * ========================= */
    public function isPartnerAccount(): bool
    {
        return $this->partner_id === null
            && $this->role?->slug === 'gestionnaire_plateforme';
    }

    public function isPrimaryTrackingUser(): bool
    {
        return $this->partner_id === null
            && $this->role?->slug === 'utilisateur_principale';
    }

    public function accountKind(): string
    {
        return $this->isPrimaryTrackingUser() ? 'PRIMARY_USER' : 'PARTNER';
    }

    public function accountKindLabel(): string
    {
        return $this->isPrimaryTrackingUser() ? 'Utilisateur principal' : 'Partenaire';
    }

    public function isLeasePartner(): bool
    {
        return $this->type_partner === self::PARTNER_TYPE_LEASE;
    }

    public function isSimplePartner(): bool
    {
        return $this->type_partner === self::PARTNER_TYPE_SIMPLE;
    }

    public function isArchived(): bool
    {
        return $this->keycloak_sync_status === self::KEYCLOAK_SYNC_ARCHIVED;
    }

    public function displayEmail(): string
    {
        $email = (string) $this->email;

        if ($email === '' || str_ends_with($email, '@fleetra.local')) {
            return '—';
        }

        return $email;
    }

    /* =========================
     * Appends
     * ========================= */
    public function getPhotoUrlAttribute(): ?string
    {
        if (!$this->photo) return null;
        $disk = config('media.disk', 'public');
        return Storage::disk($disk)->url($this->photo);
    }

    /* =========================
     * Relations
     * ========================= */
    public function voitures()
    {
        return $this->belongsToMany(Voiture::class, 'association_user_voitures', 'user_id', 'voiture_id');
    }

    public function commands()
    {
        return $this->hasMany(Commande::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'partner_id');
    }

    public function partnerUsers(): HasMany
    {
        return $this->hasMany(User::class, 'partner_id');
    }

    public function affectationVoitureActuellePartner(): HasMany
    {
        return $this->hasMany(AssociationChauffeurVoiturePartner::class, 'chauffeur_id');
    }

    public function historiqueAffectationsVoituresPartner(): HasMany
    {
        return $this->hasMany(HistoriqueAssociationChauffeurVoiturePartner::class, 'chauffeur_id')
            ->orderByDesc('start_at');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(\App\Models\Subscription::class, 'user_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(\App\Models\Payment::class, 'user_id');
    }

    public function recordedPayments(): HasMany
    {
        return $this->hasMany(\App\Models\Payment::class, 'recorded_by');
    }
}
