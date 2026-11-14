# Cahier des charges simplifié — Application de gestion d'une boutique de vêtements et de livraison

Web • Mobile • Ordinateur Windows — Version 1.0 du 12 novembre 2026 (transcription du document remis au développeur).

> Dukani généralise ce cahier des charges à **plusieurs boutiques** sur une même installation (SaaS) : tout ce qui suit
> s'applique à chaque boutique, isolée des autres. L'architecture retenue est celle d'UJUZIKA (PHP MVC maison, MariaDB),
> « une autre architecture cohérente » que la proposition du § 10.

## 1. Objectif et périmètre

Gérer les approvisionnements, les articles, les stocks, les ventes, les paiements, les livraisons, les rémunérations des
agents et les autres dépenses. Application Web, interface mobile installable (PWA) et application Windows (.exe), sur une
base de données commune. La PWA est la version mobile initiale.

## 2. Utilisateurs et autorisations

| Profil | Accès principal |
|---|---|
| Administrateur / propriétaire | Accès complet, utilisateurs, autorisations, prix et rapports. |
| Gérant | Gestion quotidienne des achats, stocks, ventes et livraisons. |
| Vendeur / caissier | Ventes, encaissements, reçus et consultation du stock. |
| Approvisionneur / magasinier | Achats, justificatifs, réceptions et inventaires. |
| Livreur | Ses livraisons, confirmations de remise et encaissements. |

Chaque personne a un compte individuel et peut cumuler plusieurs rôles. Les permissions sont vérifiées côté serveur, y
compris pour les opérations sensibles.

## 3. Parcours de gestion

Approvisionnement → réception et contrôle → mise en stock → vente ou commande → paiement et remise en boutique ou
livraison → clôture.

Les mouvements de marchandises et les mouvements d'argent sont enregistrés séparément, tout en restant liés à
l'opération d'origine. Les statuts de commande, de paiement et de livraison sont indépendants.

## 4. Articles et approvisionnements

### 4.1 Catalogue des articles

Référence unique, désignation, catégorie, photos, modèle, taille, couleur, prix d'achat, prix de vente, seuil d'alerte,
code-barres facultatif. Chaque variante (« Chemise blanche — taille M ») possède son propre stock. Un article déjà utilisé
dans une opération est archivé plutôt que supprimé. Les photos doivent pouvoir être prises ou importées depuis le téléphone.

### 4.2 Enregistrement des achats

Depuis le téléphone ou l'ordinateur : date, fournisseur, agent acheteur, articles, variantes, quantités, prix, devise,
montant payé et solde dû. Frais de transport, manutention ou douane, et photos des factures ou reçus.

Statuts : brouillon, acheté, en acheminement, réceptionné partiellement, réceptionné totalement. Enregistrer les quantités
réellement reçues et les écarts avec les achats.

**Règle essentielle** : seuls les articles réceptionnés et contrôlés augmentent le stock disponible. Un achat de 10 unités
avec réception de 8 crée une entrée de 8 ; les 2 manquantes restent à réceptionner.

Les frais d'approvisionnement peuvent être répartis sur les articles pour déterminer leur coût de revient. La méthode de
répartition doit être définie, conservée et visible pour le gestionnaire.

## 5. Gestion des stocks

Pour chaque variante : stock physique, stock réservé, stock disponible. Entrées, réservations, sorties, retours,
inventaires, pertes et articles endommagés. Chaque mouvement conserve sa date, son motif, son auteur et l'opération liée.

| Situation | Règle de gestion |
|---|---|
| Commande confirmée | Réserver la quantité et diminuer le disponible sans double déduction. |
| Remise ou départ en livraison | Enregistrer la sortie physique une seule fois ; suivre les articles confiés au livreur. |
| Annulation avant sortie | Libérer la réservation. |
| Retour ou livraison échouée | Réintégrer uniquement les articles effectivement retournés et contrôlés. |
| Inventaire ou perte | Exiger un motif et une autorisation pour corriger le stock. |

Empêcher les ventes dépassant le stock disponible. Signaler les stocks faibles. Conserver l'historique des ajustements et
éviter les doubles mouvements lors des reprises de connexion.

## 6. Ventes et paiements

### 6.1 Commandes et ventes

Ventes en boutique et commandes reçues par téléphone, WhatsApp ou autre canal. Sélection des articles, variantes et
quantités ; calcul des prix, des remises autorisées et des frais de livraison. Coordonnées du client obligatoires pour une
livraison. Acomptes autorisés, solde restant à payer affiché. Reçu imprimable et téléchargeable en PDF. Annulations,
retours et remboursements selon les permissions.

| Suivi | Statuts minimums |
|---|---|
| Commande | En attente, confirmée, annulée, clôturée. |
| Paiement | Non payé, partiellement payé, payé, partiellement remboursé, remboursé. |
| Livraison | À préparer, prête, en cours, livrée, échec, retour. |

### 6.2 Encaissements

Saisie manuelle des espèces, du mobile money et des virements bancaires. Chaque paiement conserve sa date, son montant, sa
devise, le moyen de paiement, la référence éventuelle, l'utilisateur et la commande concernée. Pas de connexion aux
opérateurs de paiement en première version. Distinguer le montant vendu du montant encaissé. Un double clic ou une
nouvelle tentative réseau ne doit pas créer un second paiement.

## 7. Livraisons

Chaque livraison : numéro de commande, client, téléphone, adresse, commune, quartier, repère, point GPS facultatif,
livreur, frais, montant à encaisser, dates prévue et réelle de remise.

Le gérant affecte la livraison. Le livreur consulte uniquement ses missions, met à jour leur statut et confirme la remise
par un code client, une signature ou une preuve appropriée. En cas d'échec ou de retour, il renseigne le motif.

Enregistrer séparément le montant encaissé par le livreur et le montant reversé à la caisse. Afficher le solde restant à
reverser. Une commande livrée ne doit pas être considérée comme financièrement réglée si son paiement reste incomplet.

Le suivi GPS en temps réel est exclu de la première version : statuts horodatés et preuves de remise.

## 8. Caisse et dépenses

Encaissements, décaissements, acomptes, remboursements, apports et retraits du propriétaire. Chaque opération : date,
montant, devise, motif, compte ou caisse, utilisateur, justificatif éventuel.

Clôture quotidienne : solde théorique, montant compté, écart constaté et justification. Les apports et retraits du
propriétaire sont distingués des ventes et des charges.

### 8.1 Agents et rémunérations

Pour chaque agent : identité, téléphone, fonction, rémunération convenue, période, primes, commissions, avances, montants
payés et solde restant. Justificatifs et historique conservés. Suivi simple, sans moteur de paie réglementaire.

Une avance déjà versée est déduite du montant restant à payer et ne produit pas un second décaissement. Une charge
constatée et son règlement doivent rester liés.

### 8.2 Autres charges

Dépenses classées : loyer, électricité, Internet, publicité, emballages, transport et autres frais. Date, bénéficiaire,
catégorie, motif, montant, devise, paiement et pièce justificative.

Un achat, un paiement d'agent ou une dépense ne doit produire qu'un seul décaissement, même si l'opération apparaît dans
plusieurs écrans.

## 9. Rapports et tableau de bord

| Indicateur | Contenu attendu |
|---|---|
| Ventes et encaissements | Totaux distincts sur une période sélectionnée. |
| Marge commerciale | Ventes nettes de retours moins coût des articles vendus. |
| Résultat de gestion estimé | Marge diminuée des charges de la période, sans double comptage. |
| Trésorerie | Soldes par caisse, compte et devise. |
| Créances et dettes | Soldes clients, fournisseurs et rémunérations restant à payer. |
| Activité et stocks | Stocks faibles, meilleures ventes et livraisons en attente. |
| Livreurs | Montants encaissés, reversés et restant à reverser. |

Filtres par période, exports Excel ou CSV. Reçus et synthèses disponibles en PDF. Pour les devises CDF et USD, conserver
le taux de chaque opération et afficher clairement la devise des totaux.

## 10. Interface et exigences techniques

Interface en français, lisible et adaptée aux téléphones. Menu : Tableau de bord, Articles, Approvisionnements, Stock,
Ventes, Clients, Livraisons, Caisse, Dépenses, Agents, Fournisseurs, Rapports et Paramètres.

Recherche des articles par nom, référence ou code-barres. API commune et base centrale. Proposition technique à confirmer :
React avec TypeScript, Node.js, PostgreSQL et Electron pour Windows. Une autre architecture cohérente reste possible.

Sécurité : connexion sécurisée, mots de passe protégés, autorisations côté serveur, protection des données clients et
journal des modifications sensibles. Sauvegardes automatiques et restauration testée.

En cas de coupure Internet, permettre la préparation locale de brouillons et afficher leur état. La validation des ventes,
paiements et mouvements de stock nécessite une connexion dans la première version. Les écritures liées doivent rester
cohérentes et résister aux tentatives répétées.

## 11. Réalisation et livrables

Code source complet, scripts de base de données et de mise à jour, application Web/PWA, installateur .exe, guides
d'installation et d'utilisation, procédure de sauvegarde et restauration, données de démonstration et résultats des tests.
Avant lancement, confirmer le nom de la boutique, les appareils et imprimantes utilisés, les règles de remise, la méthode
de coût des stocks et de répartition des frais.

## 12. Validation de la première version

1. Acheter 10 articles et en recevoir 8 : stock augmenté de 8 et reliquat de 2 visible.
2. Réserver, vendre, annuler ou retourner un article : aucune double déduction ; retour contrôlé.
3. Encaisser un acompte : solde exact ; une nouvelle tentative ne duplique pas le paiement.
4. Livrer et encaisser : preuve de remise, encaissement et reversement suivis séparément.
5. Payer une avance puis un salaire : solde correct et aucun double décaissement.
6. Se connecter comme livreur : accès limité aux missions et informations nécessaires.
7. Restaurer une sauvegarde et vérifier les parcours sur Web, mobile et Windows.

## 13. Évolutions hors première version

Boutique en ligne publique, paiements intégrés aux opérateurs, notifications WhatsApp ou SMS, suivi GPS en temps réel,
application mobile native, validation des ventes entièrement hors connexion.

## 14. Consignes de développement

Interface entièrement en français. Vraie persistance, permissions côté serveur, règles de stock et de paiement — pas une
maquette. Données fictives uniquement pour la démonstration, séparées des données de production. Ordre des modules :
comptes et permissions ; articles et variantes ; approvisionnements et réception ; stocks ; ventes et encaissements ;
livraisons et reversements ; rémunérations et dépenses ; rapports et exports. Tester les scénarios de validation
(paiements partiels, doubles clics, retours, réceptions partielles, accès non autorisés). Documenter l'installation, les
migrations, les sauvegardes et la restauration. Indiquer clairement les fonctions terminées, restantes et les services
externes à configurer ; ne pas déclarer testé ce qui ne l'a pas été. Signaler les décisions métier manquantes avant de
coder une règle irréversible ou ambiguë. Aucune fausse intégration de paiement ou de notification. Secrets hors du code source.
