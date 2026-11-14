# Dukani — guide d'utilisation

Pour les personnes de la boutique. Dukani suit la marchandise et l'argent du début à la fin :

**achat chez le fournisseur → réception et contrôle → stock → vente ou commande → paiement → remise au comptoir ou
livraison → reversement du livreur → clôture de la caisse.**

Chacun y a son compte et son rôle, et ne voit que ce dont il a besoin. Ce guide suit ce parcours rôle par rôle.

> Les écrans de Paramètres (réglages, utilisateurs, journal, sauvegarde) et « Mon compte » sont décrits ici tels qu'ils
> sont. Pour les autres rubriques, le guide décrit le parcours et les règles que l'application applique ; le détail des
> écrans peut différer légèrement.
> <!-- À COMPLÉTER PAR LE LEAD : relire les sections 3 à 7 face aux écrans définitifs (noms des boutons, ordre des champs). -->

## 1. Pour tout le monde

### Se connecter

Ouvrez l'adresse de votre boutique dans le navigateur du téléphone ou de l'ordinateur — ou l'application Dukani de
l'ordinateur — et entrez **votre numéro de téléphone** (ou votre e-mail) et votre mot de passe. Après plusieurs erreurs
de mot de passe, il faut patienter un quart d'heure. Un compte ne se prête pas : ce que vous enregistrez porte votre nom.

Sur un téléphone, le navigateur propose d'« ajouter à l'écran d'accueil » : Dukani s'ouvre alors comme une application.

### Le menu

Sur ordinateur, le menu est à gauche. Sur téléphone, les rubriques les plus utiles sont en bas de l'écran et « Plus »
ouvre les autres. Vous ne voyez que les rubriques que votre rôle autorise.

### Mon compte

Touchez votre nom, en bas du menu. Vous pouvez y changer votre nom, votre numéro, votre e-mail et votre mot de passe ;
chaque changement redemande votre **mot de passe actuel**. Changer de mot de passe déconnecte vos autres appareils. La
page rappelle vos rôles et la liste de ce qu'ils vous permettent.

Le propriétaire vous a donné un mot de passe provisoire ? À votre première connexion, Dukani vous amène sur « Mon compte »
et n'ouvre aucune autre page tant que vous n'avez pas choisi le vôtre, connu de vous seul. Vous l'avez oublié ?
Le propriétaire vous en donne un nouveau (Paramètres › Utilisateurs).

### Dollars et francs

Chaque vente, achat, paiement ou dépense se fait en **dollars (USD)** ou en **francs congolais (CDF)**, avec le **taux du
jour** (le nombre de francs pour un dollar), proposé d'office et modifiable sur l'opération. Chaque opération garde le
taux du jour où elle a été faite : changer le taux demain ne modifie pas les comptes d'hier.

### Sans connexion Internet

Un bandeau vous prévient. Vous pouvez continuer à **préparer** une saisie : elle est gardée en brouillon sur l'appareil
et revient quand vous rouvrez la page. Mais **valider** une vente, un paiement ou un mouvement de stock demande la
connexion : le bouton se réactive quand Internet revient.

### Double clic, réseau lent

Si vous appuyez deux fois sur « Valider », ou si le réseau coupe au mauvais moment et que vous renvoyez le formulaire,
Dukani n'enregistre **qu'une fois** : pas de vente, de paiement ni de sortie de caisse en double.

## 2. Le propriétaire (administrateur)

Vous avez accès à tout. Ce qui vous est propre se trouve dans **Paramètres**.

### Avant de commencer

1. **Paramètres › Boutique** : nom, téléphone, adresse, ville, et les **mentions du reçu** (RCCM, numéro d'impôt, mot de
   remerciement) imprimées en bas de chaque reçu.
2. **Paramètres › Devises** : le **taux du jour**. La devise principale (celle de vos prix et de vos rapports) a été
   choisie à la création de la boutique et ne change plus.
3. **Paramètres › Règles de gestion** :
   - la **remise maximale** qu'un vendeur peut accorder seul, en pourcentage (au-delà, il faut le gérant ou vous) ;
   - la **répartition des frais d'approvisionnement** proposée par défaut : *à la valeur* (un article cher porte plus de
     transport et de douane) ou *à la quantité* (chaque pièce porte la même part). Elle reste modifiable sur chaque achat ;
   - le coût du stock est calculé au **coût moyen pondéré** : à chaque réception, le coût d'un article devient la moyenne
     de l'ancien stock et du nouvel arrivage, frais compris. C'est lui qui sert au calcul de la marge.
4. **Paramètres › Caisses et comptes** : la liste des endroits où se trouve votre argent — caisses en espèces, comptes
   mobile money, comptes bancaires — chacun dans une seule devise. Quatre sont créés d'office (caisse et mobile money, en
   USD et en CDF).
   - Touchez **Modifier** sur un compte pour le renommer et, tant qu'il n'a aucun mouvement, y saisir son **solde de
     départ** : ce qu'il contient aujourd'hui. Il ne se saisit qu'une fois.
   - **Ajouter une caisse ou un compte** : nom, type, devise, solde initial facultatif.
   - Un compte qui a déjà servi ne change plus de type ni de devise. Il ne se supprime pas : on le **désactive**, une fois
     son solde ramené à zéro.
5. **Paramètres › Utilisateurs** : un compte par personne.

### Créer les comptes de l'équipe

**Paramètres › Utilisateurs › Nouveau compte** : nom, numéro de téléphone (un numéro = un seul compte), e-mail facultatif,
**mot de passe provisoire** (le bouton « Proposer » en fabrique un), puis les **rôles**. Sous chaque rôle, « Ce que ce rôle
autorise » en donne le détail. Une personne peut cumuler plusieurs rôles.

| Rôle | En bref |
|---|---|
| Administrateur / propriétaire | tout, y compris les comptes, les prix, les rapports, les réglages et le journal |
| Gérant | la gestion quotidienne : achats, stock, ventes, livraisons, caisse, dépenses |
| Vendeur / caissier | ventes, encaissements, reçus, clients, consultation du stock |
| Approvisionneur / magasinier | articles, achats, réceptions, inventaires |
| Livreur | ses livraisons seulement |

Communiquez à la personne son numéro et son mot de passe provisoire : elle devra choisir le sien à sa première connexion
(il en va de même après une réinitialisation).

Sur la fiche d'un compte, vous pouvez aussi :
- **réinitialiser son mot de passe** (elle est déconnectée de tous ses appareils) ;
- **désactiver le compte** quand la personne quitte la boutique. Un compte ne se supprime pas : son nom reste sur ce
  qu'il a enregistré. Il peut être réactivé.

Trois protections : la boutique garde toujours **au moins un administrateur actif** ; vous ne pouvez ni changer vos propres
rôles ni vous désactiver vous-même ; votre propre compte se modifie dans « Mon compte ».

### Surveiller

- **Tableau de bord** et **Rapports** : ventes et encaissements (deux totaux distincts), marge, résultat estimé,
  trésorerie par caisse et par devise, ce que les clients vous doivent et ce que vous devez aux fournisseurs et aux
  agents, stocks faibles, meilleures ventes, argent encore chez les livreurs. Les rapports s'exportent.
- **Paramètres › Journal** : qui a fait quoi, et quand — connexions, prix modifiés, ventes annulées, remboursements,
  ajustements de stock, clôtures, comptes créés ou modifiés, réglages changés. Pour chaque modification, la valeur
  d'avant et celle d'après. Filtrez par personne, par type d'action et par période ; exportez en CSV. Le journal ne se
  modifie pas.
- **Caisse** : les apports et retraits du propriétaire s'enregistrent à part : ce ne sont ni des ventes ni des charges.

### Protéger vos données

**Paramètres › Sauvegarde** :
- **Télécharger mes données** : un fichier contenant tout ce que votre boutique a enregistré (sans les mots de passe ni
  les photos). Il contient les coordonnées de vos clients : rangez-le en lieu sûr.
- La page indique la date de la **dernière sauvegarde complète** faite par la personne qui héberge l'application. Si elle
  a plus d'un jour, ou s'il n'y en a aucune, prévenez-la : c'est cette sauvegarde, et non votre fichier, qui permet de
  tout remettre en marche après une panne.

## 3. Le gérant

Vous tenez la boutique au quotidien : tout sauf les comptes, les réglages, le journal, les rapports, les prix de vente,
les rémunérations et les apports et retraits du propriétaire.

- **Approvisionnements** : enregistrez l'achat (fournisseur, articles, quantités, prix, devise, frais de transport, de
  manutention ou de douane, photo de la facture), suivez son acheminement, réglez le fournisseur. Ce qui reste dû au
  fournisseur est toujours affiché. Ce qui est **refusé au contrôle** n'est pas dû : la fiche de l'achat le retranche
  (« Refusé au contrôle ») ; si le fournisseur avait déjà été payé, elle affiche un « Avoir chez le fournisseur ».
- **Réception** : seul ce qui est **reçu et accepté au contrôle** entre en stock. Dix pièces achetées, huit reçues : le
  stock augmente de huit, deux restent à recevoir.
- **Stock** : validez les inventaires saisis par le magasinier, constatez une perte ou un dommage — toujours avec un
  **motif**.
- **Ventes** : comme un vendeur, et en plus : accorder une remise au-delà du plafond des vendeurs, annuler une vente,
  contrôler un retour, rembourser un client.
- **Livraisons** : préparez la commande, **affectez-la à un livreur**, suivez son statut ; recevez en caisse l'argent que
  le livreur rapporte (le **reversement**). Tant qu'il n'a pas reversé, la somme reste « à reverser » à son nom.
- **Caisse** : encaissements et décaissements divers, transferts entre caisses, et **clôture du soir** (ci-dessous).
- **Dépenses** : loyer, électricité, Internet, publicité, emballages, transport… avec leur justificatif, puis leur
  paiement. Une dépense n'est décaissée qu'une fois, même si elle apparaît dans plusieurs écrans.

### La clôture de caisse, chaque soir

Pour chaque caisse : Dukani affiche le **solde théorique** (ce qu'il devrait y avoir), vous saisissez le **montant
compté**, l'**écart** apparaît et vous le justifiez. Une fois la journée clôturée, plus aucun mouvement ne peut être
enregistré à cette date ou avant : une erreur se corrige par une opération datée du lendemain.

## 4. Le vendeur (caissier)

- **Vente au comptoir** : rubrique **Ventes**, nouvelle vente. Cherchez chaque article par son nom, sa référence ou son
  code-barres (une douchette fonctionne), choisissez la taille et la couleur, la quantité. Dukani refuse de vendre plus
  que le **stock disponible**.
- **Commande** (téléphone, WhatsApp) : même saisie, avec le client. Une commande confirmée **réserve** les articles : ils ne
  peuvent plus être vendus à quelqu'un d'autre. Pour une livraison, les coordonnées du client sont obligatoires.
- **Remise** : vous pouvez en accorder une jusqu'au plafond fixé par le propriétaire ; au-delà, appelez le gérant.
- **Paiement** : espèces, mobile money ou virement, en dollars ou en francs. Un client peut verser un **acompte** : le
  **reste à payer** est affiché et mis à jour à chaque versement. Le **reçu** s'imprime ou se télécharge en PDF.
- **Remise de la marchandise** : quand le client emporte ses articles, la vente est « remise » et les articles sortent du
  stock — une seule fois.
- **Clients** : créez et corrigez les fiches. **Stock** : consultez ce qui reste.

À retenir : *vendu* et *encaissé* sont deux choses. Une vente livrée ou remise n'est pas réglée tant que son paiement est
incomplet. Vous ne voyez ni les prix d'achat ni les marges ; annuler une vente ou rembourser revient au gérant.

## 5. Le magasinier (approvisionneur)

- **Articles** : créez l'article (référence, désignation, catégorie, photos prises au téléphone) et ses **variantes** —
  une par taille et par couleur, chacune avec son propre stock, son prix et son seuil d'alerte. Un article déjà utilisé
  ne se supprime pas : il s'archive.
- **Fournisseurs** : créez et corrigez les fiches.
- **Approvisionnements** : enregistrez l'achat et ses frais, joignez la facture.
- **Réception** : à l'arrivée, comptez et contrôlez. Saisissez ce qui est **accepté** et ce qui est **refusé** (abîmé, non
  conforme). Seul l'accepté entre en stock ; le reste à recevoir demeure visible sur l'achat. Ce qui est refusé n'est
  plus dû au fournisseur.
- **Inventaire** : comptez les rayons et saisissez les quantités trouvées. L'inventaire reste un brouillon tant que le
  gérant ou le propriétaire ne l'a pas **validé** : c'est la validation qui corrige le stock.

Vous voyez les prix d'achat et les coûts ; vous ne vendez pas et n'encaissez pas.

## 6. Le livreur

Votre menu n'a qu'une rubrique : **Mes livraisons**. Vous n'y voyez que les livraisons qui vous sont confiées, avec ce
qu'il faut pour les faire : le client, son téléphone, l'adresse, la commune, le quartier, le repère, le montant à
encaisser.

1. Au départ, la livraison passe « en cours » : les articles sortent du stock et vous sont confiés.
2. Chez le client : remettez le colis et **confirmez la remise** par le code du client, sa signature ou une autre
   preuve (photo).
3. **Encaissez** si le client paie à la livraison : saisissez le montant, la devise et le moyen de paiement. Cet argent
   est inscrit à votre nom.
4. Client absent, refus, mauvaise adresse : déclarez l'**échec** ou le **retour**, avec le motif. Rapportez les articles :
   ils ne reviennent en stock qu'après contrôle à la boutique. Quand tout est revenu et contrôlé sans que la livraison
   ait abouti, les frais de livraison ne sont plus dus par le client (un acompte éventuel lui est remboursé).
5. De retour, **remettez l'argent à la caisse**. La personne qui le reçoit enregistre le reversement ; votre « reste à
   reverser » retombe à zéro.

## 7. Agents et rémunérations (propriétaire)

Dans **Agents** : la fiche de chaque personne qui travaille pour la boutique (fonction, rémunération convenue), ses
**avances** et ses **rémunérations** par période (base, primes, commissions, retenues). Une avance est décaissée une
seule fois, le jour où elle est versée ; elle est ensuite **déduite** de la rémunération : le reste à payer en tient compte
et l'avance ne sort pas une seconde fois de la caisse.

## 8. Questions fréquentes

- **« Stock insuffisant »** : le disponible est le stock présent moins ce qui est réservé pour des commandes confirmées.
  Vérifiez s'il reste une réception à faire ou une commande à annuler.
- **« Solde insuffisant »** : la caisse choisie ne contient pas la somme. Choisissez-en une autre ou faites un transfert.
- **« … est clôturée jusqu'au… »** : la journée est close pour cette caisse. Enregistrez l'opération à la date du
  lendemain.
- **« Accès refusé »** : votre rôle ne permet pas cette page. Demandez au propriétaire.
- **« Votre session a expiré »** : après huit heures sans activité, ou si votre mot de passe a été changé, il faut se
  reconnecter. Sur un téléphone partagé, déconnectez-vous en partant (bouton en bas du menu).
- **Une erreur de saisie ?** On ne supprime pas ce qui a servi : une vente s'annule avec un motif, un stock se corrige
  par un ajustement motivé, un mouvement de caisse par le mouvement inverse. Tout reste visible dans le journal.
