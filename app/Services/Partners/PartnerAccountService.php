<?php

namespace App\Services\Partners;

/**
 * Compatibilité ancienne injection.
 *
 * Le projet actuel ne gère pas les partenaires via une table/model Partner.
 * Un partenaire est uniquement un User avec partner_id = NULL.
 * Le vrai service métier est App\Services\Users\PartnerUserAccountService.
 */
class PartnerAccountService extends \App\Services\Users\PartnerUserAccountService
{
}
