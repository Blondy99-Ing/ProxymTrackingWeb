<?php

namespace App\Console\Commands;

use App\Services\GpsControlService;
use Illuminate\Console\Command;

/**
 * Rafraîchit, hors requête web, le cache des statuts online des boîtiers GPS.
 *
 * getDeviceList (18gps) calcule déjà le statut en ligne côté fournisseur —
 * aucun calcul heart_time/server_time nécessaire côté app pour ce cache.
 * C'est un appel de flotte complète (un par compte), donc à ne jamais
 * déclencher pendant une requête web (temps de réponse variable) : cette
 * commande planifiée fait le travail à intervalle régulier, et les pages
 * se contentent de lire le cache pour répondre instantanément.
 */
class RefreshGpsOnlineMapCommand extends Command
{
    protected $signature = 'gps:refresh-online-map';

    protected $description = 'Rafraîchit le cache des statuts online GPS (device-list 18gps)';

    public function handle(GpsControlService $gps): int
    {
        $map = $gps->refreshLiveOnlineMap();

        if (empty($map)) {
            $this->warn('Aucun boîtier retourné par le provider : le cache précédent est conservé.');

            return self::SUCCESS;
        }

        $this->info('Statuts online GPS rafraîchis : ' . count($map) . ' boîtier(s).');

        return self::SUCCESS;
    }
}
