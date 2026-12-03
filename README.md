# FLEETRA V1 — Backoffice de supervision GPS

> **Composant de l'ancienne plateforme FLEETRA.** Ce dépôt correspond à l'application web d'administration et de supervision interne. Il fonctionne avec le portail partenaires et le service de synchronisation des événements. Il ne représente pas, à lui seul, l'ensemble de la plateforme.

## Vue d'ensemble

FLEETRA V1 est une plateforme métier de suivi et de gestion de flotte de véhicules équipés de GPS. Son architecture sépare les besoins de **supervision interne**, les opérations des **partenaires** et la **synchronisation des données de terrain**.

Ce dépôt implémente le **backoffice interne** : une interface pour suivre la flotte globale, consulter les positions et alertes, administrer des données métier et déclencher certaines opérations GPS.

### Point distinctif de l'écosystème

Au-delà du tracking GPS, l'ancienne plateforme relie la **supervision opérationnelle** à un parcours de **recouvrement et de gestion des coupures moteur en cas d'impayés de leasing**. Cette automatisation est implémentée principalement dans le **portail partenaire Laravel**, avec les contrats et échéances issus de l'API Django externe ; le présent backoffice ne se présente pas comme son orchestrateur.

## Écosystème FLEETRA — composants liés

| Composant | Rôle | Dépôt |
| --- | --- | --- |
| **Backoffice interne** (ce dépôt) | Administration et supervision transversale | [ProxymTrackingWeb](https://github.com/Blondy99-Ing/ProxymTrackingWeb) |
| **Portail partenaires** | Gestion et suivi de la flotte accessible à chaque partenaire | [PartenaireTrackingWeb](https://github.com/Blondy99-Ing/PartenaireTrackingWeb) |
| **Service de synchronisation** | Acheminement quasi temps réel des positions et alertes | [WebhookTempsReelTracking](https://github.com/Blondy99-Ing/WebhookTempsReelTracking) |
| **Service de recouvrement** (développé par une autre équipe) | API financière : contrats, échéances, paiements, pénalités et statistiques ; intégrée au portail partenaire | [recouvrement](https://github.com/Proxymobility01/recouvrement) |

### Relation avec le service de recouvrement

Le service [recouvrement](https://github.com/Proxymobility01/recouvrement) est une **API indépendante Django REST Framework**, qui centralise les contrats, les échéances, les paiements et les règles financières. Son **intégration API a été vérifiée dans [PartenaireTrackingWeb](https://github.com/Blondy99-Ing/PartenaireTrackingWeb)**. Le présent dépôt est le **backoffice de supervision GPS** : aucune communication directe entre ce backoffice et l'API Django n'est affirmée ici sans vérification spécifique.

Les composants constituent un écosystème métier interconnecté, mais ils n'ont pas nécessairement été livrés à la même date.

## Fonctionnalités observables dans le code

- **Tableau de bord global** : synthèse des véhicules, positions, états et alertes.
- **Supervision** : consultation des véhicules, trajets et historiques de positions.
- **Alertes opérationnelles** : consultation, actualisation et notifications d'événements.
- **Opérations métier** : modules liés aux utilisateurs, associations, recouvrement et commandes GPS.
- **Rafraîchissement ciblé** : cache Redis et événements de mise à jour de la flotte et des statistiques.
- **Communication interservices** : réception des demandes de rafraîchissement émises par le service Node.js.

Ces modules sont décrits à partir de l'arborescence et des contrôleurs présents dans le dépôt ; leur disponibilité exacte dépend de la configuration et de la version déployée.

## Coupure automatique pour impayés : vue d'ensemble métier

L'ancienne plateforme FLEETRA intègre, **côté portail partenaire**, une logique de coupure moteur liée au non-paiement des échéances de leasing. Le service de recouvrement Django reste la **source de vérité financière** (contrats, échéances et paiements) ; l'intégration Laravel consomme ses données pour alimenter les règles de gestion des véhicules.

Le mécanisme métier distingue la **lecture des échéances impayées**, les **règles et conditions de coupure**, puis la **transmission d'une commande au dispositif GPS** par les composants concernés. La confirmation de paiement doit être prise en compte avant toute exécution ou répétition de commande. Les exemptions, pardons, commandes en attente, reprises et erreurs de communication constituent des cas à vérifier explicitement pour éviter les coupures injustifiées.

**Périmètre de ce dépôt :** ce backoffice assure principalement la supervision interne GPS. La logique d'intégration financière et les services historiques de coupure se trouvent surtout dans [PartenaireTrackingWeb](https://github.com/Blondy99-Ing/PartenaireTrackingWeb). Ce README présente la relation métier **sans attribuer au backoffice une exécution autonome de ce moteur**.

**Contribution :** Patrick Blondy BIKA SAM a assuré le développement et l'intégration technique de FLEETRA V1, dont l'intégration du recouvrement avec la plateforme ; il a participé à la conception du service Django, **mais n'en a pas développé le code**.

## Stack technique

- **Application web :** PHP, Laravel, Blade, JavaScript, Tailwind CSS.
- **Données et performance :** MySQL, Redis et mécanismes de cache.
- **Communication :** API HTTP, webhooks internes, **Server-Sent Events (SSE)**.
- **Qualité / environnement :** Composer, npm/Vite, tests Laravel/Pest présents dans la structure.

## Fonctionnement du rafraîchissement

```text
Base de données GPS (positions et alertes)
                 |
                 v
WebhookTempsReelTracking (Node.js)
                 |
       requêtes HTTP internes
                 |
                 v
DashboardWebhookController (Laravel)
                 |
                 v
DashboardCacheService / Redis
                 |
                 v
DashboardController / flux SSE
                 |
                 v
Tableau de bord du backoffice
```

Le contrôleur de webhook reçoit des événements de rafraîchissement relatifs notamment à la flotte, aux statistiques et aux alertes. Le tableau de bord utilise un flux SSE pour transmettre au navigateur des notifications telles que `vehicle.updated`, `alerts.updated` ou `alert.new`.

**Précision :** l'alimentation des données repose sur une synchronisation périodique à faible latence, et non sur une connexion GPS → navigateur directement en WebSocket.

## Points d'entrée du code

- [DashboardController.php](app/Http/Controllers/DashboardController.php) — affichage et flux SSE.
- [DashboardWebhookController.php](app/Http/Controllers/DashboardWebhookController.php) — réception des demandes internes de rafraîchissement.
- [DashboardCacheService.php](app/Services/DashboardCacheService.php) — cache Redis et gestion des mises à jour.
- [routes/api.php](routes/api.php) et [routes/web.php](routes/web.php) — endpoints et parcours web.

## Responsabilité du développement

**Responsable du développement de FLEETRA V1 : Patrick Blondy BIKA SAM.**

J'ai assuré la responsabilité du développement de l'ensemble de l'ancienne plateforme FLEETRA, couvrant les trois composants complémentaires : **backoffice interne (ProxymTrackingWeb)**, **portail partenaires (PartenaireTrackingWeb)** et **service Node.js de synchronisation GPS et alertes (WebhookTempsReelTracking)**.

Cette responsabilité porte sur la réalisation technique globale et la cohérence des composants. Elle ne signifie pas nécessairement que chaque ligne de code a été écrite personnellement et n'affecte pas les droits de propriété intellectuelle du produit.

**Concernant le service de recouvrement (Django) :** j'ai **participé à sa conception** et **assuré son intégration avec l'ancienne plateforme FLEETRA**, principalement via le portail partenaire et ses échanges API. **Je n'ai pas développé le service de recouvrement lui-même.** Celui-ci est un composant distinct, réalisé par d'autres développeurs. Ma responsabilité du développement global de FLEETRA V1 mentionnée ci-dessus concerne les trois composants FLEETRA (backoffice, portail partenaire et synchronisation GPS), **pas** le code source du service de recouvrement.

## Périmètre et confidentialité

Projet professionnel : vérifier les autorisations de publication du code et des visuels avant toute diffusion externe. Ne pas exposer de secrets, données clients, identifiants GPS ou paramètres de production.

**Ce dépôt documente l'ancienne génération Laravel de FLEETRA ; il ne doit pas être confondu avec la nouvelle plateforme FLEETRA.**
