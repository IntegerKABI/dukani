# Contribuer à Dukani

Merci de vouloir améliorer Dukani. Ce logiciel tient le stock et la caisse de vraies boutiques : une contribution est
bienvenue quand elle est **simple à relire, testée, et fidèle aux règles de gestion**. La référence complète est
[CLAUDE.md](CLAUDE.md) (architecture, conventions, contrats entre modules) ; ce qui suit en est le résumé.

## Avant de commencer

1. Installez le projet en local : [docs/INSTALLATION.md](docs/INSTALLATION.md) (`php scripts/installer.php --demo`).
2. Lisez [CLAUDE.md](CLAUDE.md) et, pour toute vue, [docs/DESIGN.md](docs/DESIGN.md) (la page `?page=guide`, une fois
   connecté, montre chaque composant en vrai).
3. Pour une nouvelle fonction ou une règle de gestion, ouvrez d'abord une discussion : une règle ambiguë ou irréversible
   (argent, stock) se décide avant de se coder.

## Les règles du projet

- **Tout est en français** : interface, messages, noms de variables, de tables, de classes CSS, commentaires.
- **Aucune dépendance** : ni framework, ni Composer, ni npm, ni CDN, ni ressource externe. PHP 8.2, MariaDB, HTML, CSS et
  JavaScript écrits à la main. (Seule exception : `bureau/`, l'enveloppe Windows, qui a besoin d'Electron pour être
  fabriquée.)
- **Un module = ses fichiers** : `controllers/XControleur.php`, `models/X.php`, `views/<module>/`,
  `config/routes/<module>.php`, `assets/css/<module>.css`, `assets/js/<module>.js`, `tests/test_<module>.php`. On ne met
  rien de propre à un module dans `assets/css/app.css` ou `assets/js/app.js`, et on ne modifie pas le socle (`index.php`,
  `core/`, `views/layout/`, `views/partiels/`) sans en parler.
- **Sécurité de contenu stricte** : jamais d'attribut `style="…"`, de balise `<style>`, de `<script>` en ligne ni de
  `onclick=`. Un comportement se déclare par un attribut `data-…`, un style par une classe.
- **Contrôleur** : `exiger_permission('x.y')` en tête de chaque action, `csrf_verifier()` en tête de chaque POST, jamais de
  vue après un POST (message `flash()` puis `rediriger()`). Les permissions se vérifient côté serveur ; `peut()` dans une
  vue ne sert qu'à masquer ce qui serait refusé.
- **Modèle** : requêtes préparées, et **chaque requête filtrée par `boutique_id()`** — une boutique ne voit jamais les
  données d'une autre, et un identifiant venu du navigateur n'est jamais cru. Écritures liées dans `transaction()`.
- **Vue** : tout ce qui vient de la base passe par `e()` ; montants par `argent()`, dates par `date_courte()` ou
  `date_heure()`. Mobile d'abord : chaque écran se vérifie à 360 px de large.
- **Marchandise et argent** : `Stock` est seul à modifier le stock, `Tresorerie` seule à écrire les mouvements de caisse.
  Chaque écriture porte une clé d'idempotence ; tout formulaire qui crée une écriture porte `jeton_champ()` et passe par
  `Operation::unique()` : un double clic ou une nouvelle tentative réseau n'enregistre rien en double.
- **On ne supprime pas ce qui a servi** : on archive, on désactive ou on annule avec un motif. Toute modification sensible
  (prix, annulation, remboursement, ajustement, clôture, comptes, réglages) passe par `Journal::noter()` — jamais un mot
  de passe dans le journal.
- **Devises** : chaque opération garde sa devise et son taux ; un rapport convertit au taux de l'opération, jamais au
  taux du jour.
- **Base de données** : `sql/schema.sql` est rejouable. Une évolution s'ajoute en fin de fichier
  (`ALTER TABLE … ADD COLUMN IF NOT EXISTS`) et s'applique par `php scripts/installer.php`.
- **Secrets hors du code** : rien de propre à un serveur dans `config/config.php` ; mots de passe et adresses vont dans
  `config/config.local.php` ou `dukani.config.php`, jamais versionnés.
- **Commentaires** : dire le *pourquoi* (la règle de gestion), pas paraphraser le code.
- **Pas de faux** : aucune fausse intégration de paiement ou de notification, aucune donnée inventée hors de la boutique
  de démonstration, aucun témoignage ni chiffre d'usage dans les pages publiques.

## Tests

```
php -l chemin/du/fichier.php       # syntaxe
php tests/lancer.php <module>      # scénarios du module, sur une base jetable dukani_test_<module>
php tests/lancer.php               # tout
php tests/http.php vendeur "page=ventes"   # une page vue par un rôle : code HTTP, messages, erreurs PHP
```

Toute contribution qui touche une règle de gestion vient avec ses tests dans `tests/test_<module>.php` — au minimum : la
règle principale, le rejeu (la même opération envoyée deux fois), le refus pour un rôle non autorisé, l'étanchéité entre
deux boutiques. Les outils sont dans `tests/outils.php` (`section`, `verifier`, `egal`, `leve`, `connecter_comme`,
`connecter_autre_boutique`…). Un test ne doit jamais toucher une base de production.

**Ne déclarez pas « testé » ce qui ne l'a pas été.** Dans la description de votre contribution, dites ce que vous avez
exécuté (et son résultat réel), ce que vous avez vérifié à la main, et ce que vous n'avez pas pu essayer.

## Proposer une modification

1. Une branche par sujet, des changements limités à ce sujet.
2. Messages de commit en français, à l'infinitif ou au présent : « Refuser la désactivation d'une caisse non vide ».
3. Vérifiez la liste de [docs/DESIGN.md](docs/DESIGN.md) § 20 pour toute vue (CSP, 360 px, libellés, confirmation des
   actions irréversibles).
4. Mettez à jour la documentation touchée (`docs/`, `CLAUDE.md` si un contrat entre modules change, `README.md` › « État
   réel »).
5. Ouvrez la demande de fusion en décrivant le besoin, la règle retenue, les tests lancés et leurs résultats.

## Signaler un problème

Décrivez ce que vous faisiez, ce que vous attendiez et ce qui s'est passé, avec le rôle du compte utilisé et, si possible,
les étapes pour le reproduire. **Une faille de sécurité** (accès aux données d'une autre boutique, contournement d'une
permission, fuite de mot de passe) se signale en privé aux mainteneurs, pas dans un ticket public.

## Licence

En contribuant, vous acceptez que votre contribution soit publiée sous la [licence MIT](LICENSE) du projet.
