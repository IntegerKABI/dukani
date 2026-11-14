# Dukani pour Windows — l'application de bureau (.exe)

Dukani est un site : la boutique vit sur un serveur, et se consulte depuis un navigateur ou un téléphone. La version
Windows est une **enveloppe** (Electron) : une fenêtre dédiée, avec son icône sur le Bureau, qui ouvre l'adresse de votre
installation — sans barre d'adresse ni onglets. Elle **n'embarque ni serveur ni base de données** : sans connexion à
l'installation, elle affiche un écran « Boutique injoignable ». Web, téléphone et Windows voient donc toujours les mêmes
données.

Tout est dans le dossier `bureau/` (interdit au web par le `.htaccess`) :

| Fichier | Rôle |
|---|---|
| `package.json` | dépendances de développement (`electron`, `electron-builder`) et réglages de l'installateur (NSIS, `appId` `org.dukani.bureau`, nom « Dukani ») |
| `main.js` | fenêtre unique, lecture de l'adresse, navigation limitée à l'installation, écran de panne |
| `prechargement.js` | pont minimal entre les deux écrans locaux et `main.js` (jamais exposé au site) |
| `pages/` | écran du premier lancement (`reglage.html`) et écran « Boutique injoignable » (`injoignable.html`), leur style et leur script |

Electron et electron-builder sont les **seules dépendances npm du projet**, cantonnées à `bureau/` et utiles uniquement à
qui fabrique l'installateur : l'application elle-même (PHP) n'en a aucune.

## 1. Fabriquer l'installateur

Prérequis : Windows 10 ou 11 (64 bits), [Node.js](https://nodejs.org) 20 ou plus récent, une connexion Internet (le
premier passage télécharge Electron et NSIS : environ 200 Mo).

```
cd bureau
npm install
npm run dist
```

Résultat : `bureau/dist/Dukani-Installation-1.0.0.exe` (environ 116 Mo). `bureau/node_modules/` et `bureau/dist/` sont
ignorés par Git. Le numéro de version est celui de `bureau/package.json`. L'icône est tirée de
`assets/img/icone-512.png`.

Pour essayer sans installer : `npm start` (au premier passage, Electron télécharge son exécutable), ou lancez directement
`bureau/dist/win-unpacked/Dukani.exe` après `npm run dist`.

## 2. Installer et régler l'adresse

Double-cliquez sur `Dukani-Installation-1.0.0.exe` : l'assistant propose le dossier d'installation, crée un raccourci
sur le Bureau et dans le menu Démarrer, et inscrit Dukani dans « Applications installées » (désinstallation habituelle).
Installation pour l'utilisateur courant, sans droits d'administrateur. Installation silencieuse (parc de postes) :
`Dukani-Installation-1.0.0.exe /S`.

L'installateur **n'est pas signé** : Windows SmartScreen affiche « Windows a protégé votre ordinateur » au premier
lancement ; cliquez sur *Informations complémentaires* puis *Exécuter quand même*. Pour supprimer cet avertissement, il
faut un certificat de signature de code (payant) déclaré à electron-builder (`CSC_LINK`, `CSC_KEY_PASSWORD`).

**L'adresse de la boutique** est cherchée dans cet ordre :

1. un fichier `dukani.json` placé **à côté de `Dukani.exe`** (dossier d'installation) — pratique pour préparer plusieurs
   postes ; l'adresse ne peut alors plus être changée à l'écran :
   ```json
   { "adresse": "https://boutique.exemple.com" }
   ```
2. sinon, le réglage de l'utilisateur, enregistré au premier lancement dans `%APPDATA%\Dukani\dukani.json` ;
3. sinon, l'écran du premier lancement la demande. `https://` est ajouté s'il manque ; une adresse du réseau de la
   boutique (`http://192.168.1.10/boutiques/`) est acceptée.

Menu *Dukani › Adresse de la boutique…* pour la changer ensuite ; *Navigation* pour revenir en arrière ou actualiser (F5).

## 3. Ce que l'enveloppe garantit

- La page de l'installation n'a accès à rien de l'ordinateur : `contextIsolation: true`, `nodeIntegration: false`, bac à
  sable activé. Le pont `window.dukaniBureau` n'existe que sur les deux écrans locaux, et `main.js` revérifie l'origine de
  chaque message.
- La navigation est limitée à l'installation (même origine, même dossier). Tout autre lien `http(s)`, `mailto:` ou `tel:`
  s'ouvre dans le navigateur ou l'application du système ; les autres protocoles sont ignorés. Une seule fenêtre : un lien
  « nouvel onglet » de l'installation s'ouvre dans la même fenêtre.
- Appareil photo et position ne sont accordés qu'à l'installation ; toute autre permission est refusée.
- Si le serveur ne répond pas (coupure, adresse fausse, certificat refusé) : écran « Boutique injoignable » avec
  *Réessayer* et *Changer l'adresse* ; la tentative reprend seule au retour de la connexion.
- Une seule instance : relancer Dukani ramène la fenêtre déjà ouverte au premier plan.

## 4. Ce qui a été réellement fait et essayé (14 novembre 2026)

Sur le poste de développement (Windows 10 Pro 64 bits, Node.js 24, Electron 45.3.2, electron-builder 26.18.0) :

| Étape | Résultat |
|---|---|
| `npm install` | réussi, 50 s |
| `npm run dist` | réussi, environ 4 min : `dist/Dukani-Installation-1.0.0.exe`, 115,7 Mo, non signé |
| `npm start` (mode développement) | fenêtre ouverte sur l'écran du premier lancement |
| Lancement de `dist/win-unpacked/Dukani.exe` avec un `dukani.json` pointant sur `http://localhost/boutiques/` | fenêtre ouverte sur la page d'accueil de Dukani ; Apache a reçu ses requêtes (page, feuilles de style, scripts, service worker) |
| Même exécutable, adresse injoignable (`http://localhost:59999/`) | écran « Dukani — boutique injoignable » |
| Même exécutable, sans aucun réglage | écran du premier lancement « Dukani — adresse de la boutique » |
| Premier lancement piloté par le protocole de débogage | adresse invalide refusée avec son message ; adresse valide enregistrée dans `%APPDATA%\Dukani\dukani.json` puis boutique ouverte ; `require` et `process` absents de la page ; pont absent du site distant ; lien `ftp://` et `window.open` hors installation bloqués |
| Installateur en mode silencieux (`/S /D=<dossier d'essai>`) | code 0 : `Dukani.exe`, désinstalleur, raccourcis Bureau et menu Démarrer, entrée « Dukani 1.0.0 » créés ; l'application installée s'ouvre sur la boutique |
| Désinstallation silencieuse | code 0 : exécutable, raccourcis et entrée retirés |

**Non essayé** : l'assistant d'installation à l'écran (seul le mode silencieux l'a été) et l'avertissement SmartScreen ;
un parcours complet de la boutique dans la fenêtre (connexion, vente, impression d'un reçu, téléchargement d'un PDF ou
d'un CSV, prise de photo) ; l'ouverture d'un lien `https` extérieur dans le navigateur du système ; une installation en
`https` réelle ; Windows 11 ; un poste sans Node.js (l'installateur n'en a pas besoin, mais cela n'a pas été vérifié sur
une machine vierge). La position GPS dans Electron demande un service de localisation que l'enveloppe ne configure
pas : le point GPS facultatif d'une livraison se relève depuis le téléphone.
