<?php

namespace App\Http\Controllers\Recouvrement;

use App\Models\Employe;
use App\Models\User;
use App\Services\Leases\RecouvrementContext;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Résolution du partenaire "lease" ciblé par le filtre de l'onglet Recouvrement
 * interne, partagée par tous les contrôleurs Recouvrement.
 *
 * Le choix du partenaire est porté par le query param `partner_id`, mémorisé en
 * session pour rester actif quand on navigue entre les sous-pages (Historique,
 * Règles, Paiements...) sans avoir à le resélectionner à chaque fois.
 */
trait ResolvesRecouvrementPartner
{
    /**
     * Partenaires "lease" éligibles au filtre (compte principal, type LEASE_PARTNER).
     */
    protected function leasePartnersForFilter(): Collection
    {
        return User::query()
            ->whereNull('partner_id')
            ->where('type_partner', User::PARTNER_TYPE_LEASE)
            ->orderBy('nom')
            ->orderBy('prenom')
            ->get(['id', 'nom', 'prenom', 'email', 'type_partner']);
    }

    /**
     * Résout le partenaire actuellement sélectionné dans le filtre, initialise
     * le RecouvrementContext pour la requête, et renvoie le partenaire (ou null
     * si aucun partenaire lease n'est encore sélectionné).
     */
    protected function resolveSelectedPartner(Request $request, RecouvrementContext $context): ?User
    {
        /** @var Employe $employe */
        $employe = auth('web')->user();

        $requestedId = $request->query('partner_id');

        if ($requestedId !== null) {
            $partnerId = (int) $requestedId;
        } else {
            $partnerId = (int) $request->session()->get('recouvrement.selected_partner_id', 0);
        }

        $partner = $partnerId > 0
            ? User::query()
                ->whereNull('partner_id')
                ->where('type_partner', User::PARTNER_TYPE_LEASE)
                ->find($partnerId)
            : null;

        if ($partner) {
            $request->session()->put('recouvrement.selected_partner_id', $partner->id);
            $context->setForPartner($partner, $employe);
        }

        return $partner;
    }

    protected function partnerLabel(User $partner): string
    {
        $name = trim(($partner->prenom ?? '') . ' ' . ($partner->nom ?? ''));

        return $name !== '' ? $name : ('Partenaire #' . $partner->id);
    }
}
