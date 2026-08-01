<?php

namespace App\Services\Leases;

use App\Models\Employe;
use App\Models\User;
use RuntimeException;

/**
 * Contexte "acteur / partenaire ciblé" pour l'onglet Recouvrement interne.
 *
 * Les services métier portés depuis PartenaireTrackingWeb (LeaseForgivenessService,
 * LeaseCutoffRuleService, etc.) attendent un `User $actor` — un partenaire ou un
 * membre de son staff — pour résoudre le partenaire concerné ET tracer qui a agi.
 *
 * Ici, celui qui agit est un membre du staff interne Proxym (`App\Models\Employe`,
 * table `employes`, sans rapport avec `users`), qui choisit un partenaire dans un
 * filtre. On construit donc un `User` synthétique, JAMAIS persisté :
 * - `partner_id` = l'ID du partenaire ciblé (comme un membre du staff de ce
 *   partenaire) → resolvePartnerId() résout correctement vers le bon partenaire ;
 * - les champs de nom/identité reflètent le VRAI employé interne agissant, avec
 *   mention explicite du partenaire pour le compte duquel il agit, pour que
 *   l'historique reste honnête et auditable.
 */
class RecouvrementContext
{
    private ?User $targetPartner = null;
    private ?User $actingUser = null;
    private ?Employe $employe = null;

    public function setForPartner(User $targetPartner, Employe $employe): void
    {
        if ($targetPartner->partner_id !== null) {
            throw new RuntimeException('RecouvrementContext: le partenaire ciblé doit être un compte principal (partner_id NULL).');
        }

        $this->targetPartner = $targetPartner;
        $this->employe = $employe;

        $employeName = trim(($employe->prenom ?? '') . ' ' . ($employe->nom ?? '')) ?: ('Employé #' . $employe->id);
        $partnerName = trim(($targetPartner->prenom ?? '') . ' ' . ($targetPartner->nom ?? '')) ?: ('Partenaire #' . $targetPartner->id);

        $actor = new User();
        $actor->id = $employe->id;
        $actor->partner_id = $targetPartner->id;
        $actor->prenom = $employe->prenom;
        $actor->nom = $employe->nom;
        $actor->email = $employe->email;
        $actor->nom_complet = $employeName . ' (staff interne Fleetra, pour le compte ' . $partnerName . ')';

        $this->actingUser = $actor;
    }

    public function targetPartner(): User
    {
        if (! $this->targetPartner) {
            throw new RuntimeException('RecouvrementContext: aucun partenaire sélectionné pour cette requête.');
        }

        return $this->targetPartner;
    }

    public function actingUser(): User
    {
        if (! $this->actingUser) {
            throw new RuntimeException('RecouvrementContext: aucun acteur défini pour cette requête.');
        }

        return $this->actingUser;
    }

    public function employe(): Employe
    {
        if (! $this->employe) {
            throw new RuntimeException('RecouvrementContext: aucun employé défini pour cette requête.');
        }

        return $this->employe;
    }

    public function partnerId(): int
    {
        return $this->targetPartner()->id;
    }

    public function isReady(): bool
    {
        return $this->targetPartner !== null && $this->actingUser !== null;
    }
}
