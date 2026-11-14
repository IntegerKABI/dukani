// Dukani pour Windows — enveloppe Electron.
//
// Dukani est un site : cette application n'embarque NI serveur NI base de données. Elle ouvre l'adresse de votre
// instance (https://…) dans une fenêtre dédiée, sans barre d'adresse ni onglets. Les données restent sur le serveur :
// le téléphone (PWA), le navigateur et cette fenêtre voient la même boutique.
//
// Adresse de l'instance, cherchée dans cet ordre :
//   1. dukani.json à côté de l'exécutable (posé par la personne qui installe les postes : {"adresse": "https://…"}) ;
//   2. dukani.json dans le dossier de réglages de l'utilisateur (écrit par l'écran du premier lancement) ;
//   3. sinon, l'écran du premier lancement la demande.
//
// Sécurité : la page distante n'a accès à rien de Node (contextIsolation, sandbox, pas de nodeIntegration) ; la
// navigation est limitée à l'origine de l'instance, tout autre lien s'ouvre dans le navigateur du système ; seules
// les pages locales de ce dossier (pages/) peuvent parler au processus principal, par trois messages.
'use strict';

const { app, BrowserWindow, Menu, ipcMain, session, shell } = require('electron');
const fs = require('node:fs');
const path = require('node:path');
const { pathToFileURL } = require('node:url');

const FICHIER_REGLAGE = 'dukani.json';
const PAGES = path.join(__dirname, 'pages');
const PAGE_REGLAGE = path.join(PAGES, 'reglage.html');
const PAGE_INJOIGNABLE = path.join(PAGES, 'injoignable.html');

let fenetre = null;
let adresse = null;      // adresse de l'instance (URL validée, avec « / » final)
let impose = false;      // vrai si l'adresse vient du fichier posé à côté de l'exécutable (non modifiable à l'écran)

// ------------------------------------------------------------------ Réglage : adresse de l'instance

/** Dossier de l'exécutable installé (ou de la version portable) ; en développement, ce dossier-ci. */
function dossierExecutable() {
    if (process.env.PORTABLE_EXECUTABLE_DIR) {
        return process.env.PORTABLE_EXECUTABLE_DIR;
    }
    return app.isPackaged ? path.dirname(process.execPath) : __dirname;
}

function fichierUtilisateur() {
    return path.join(app.getPath('userData'), FICHIER_REGLAGE);
}

/**
 * Valide une adresse saisie : http(s) seulement, sans identifiants ; « https:// » est ajouté s'il manque.
 * Renvoie l'adresse normalisée (terminée par « / ») ou null.
 */
function adresseValide(saisie) {
    let texte = String(saisie || '').trim();
    if (texte === '') {
        return null;
    }
    if (!/^[a-z][a-z0-9+.-]*:\/\//i.test(texte)) {
        texte = 'https://' + texte;
    }
    let url;
    try {
        url = new URL(texte);
    } catch (e) {
        return null;
    }
    if (!['http:', 'https:'].includes(url.protocol) || url.username !== '' || url.password !== '' || url.hostname === '') {
        return null;
    }
    // On garde le dossier (ex. http://192.168.1.10/boutiques/), jamais la page ni ses paramètres.
    let chemin = url.pathname.replace(/index\.php$/i, '');
    if (!chemin.endsWith('/')) {
        chemin += '/';
    }
    return url.origin + chemin;
}

function lireReglage(fichier) {
    try {
        const contenu = JSON.parse(fs.readFileSync(fichier, 'utf8'));
        return adresseValide(contenu && contenu.adresse);
    } catch (e) {
        return null;
    }
}

function chargerReglage() {
    const pose = lireReglage(path.join(dossierExecutable(), FICHIER_REGLAGE));
    if (pose) {
        adresse = pose;
        impose = true;
        return;
    }
    adresse = lireReglage(fichierUtilisateur());
    impose = false;
}

function enregistrerReglage(nouvelle) {
    fs.mkdirSync(path.dirname(fichierUtilisateur()), { recursive: true });
    fs.writeFileSync(fichierUtilisateur(), JSON.stringify({ adresse: nouvelle }, null, 2) + '\n', 'utf8');
    adresse = nouvelle;
    impose = false;
}

// ------------------------------------------------------------------ Navigation

function origine(url) {
    try {
        return new URL(url).origin;
    } catch (e) {
        return '';
    }
}

/** Vrai si l'adresse appartient à l'instance : même origine ET même dossier de départ. */
function dansInstance(url) {
    return adresse !== null && origine(url) === origine(adresse) && new URL(url).pathname.startsWith(new URL(adresse).pathname);
}

/** Vrai pour les pages locales de l'enveloppe (écran de réglage, écran « serveur injoignable »). */
function pageLocale(url) {
    return typeof url === 'string' && url.startsWith(pathToFileURL(PAGES).href + '/');
}

/** Ouvre un lien extérieur dans le navigateur ou l'application du système (seulement des protocoles sans danger). */
function ouvrirDehors(url) {
    try {
        if (['http:', 'https:', 'mailto:', 'tel:'].includes(new URL(url).protocol)) {
            shell.openExternal(url);
        }
    } catch (e) { /* adresse illisible : on n'ouvre rien */ }
}

function afficherReglage(message) {
    const options = { query: { adresse: adresse || '', impose: impose ? '1' : '' } };
    if (message) {
        options.query.message = message;
    }
    fenetre.loadFile(PAGE_REGLAGE, options);
}

function afficherInjoignable(detail) {
    fenetre.loadFile(PAGE_INJOIGNABLE, { query: { adresse: adresse || '', detail: detail || '', impose: impose ? '1' : '' } });
}

function ouvrirInstance() {
    if (!adresse) {
        afficherReglage();
        return;
    }
    fenetre.loadURL(adresse).catch(() => { /* l'échec est traité par did-fail-load */ });
}

// ------------------------------------------------------------------ Fenêtre

function creerMenu() {
    const modele = [
        {
            label: 'Dukani',
            submenu: [
                { label: 'Accueil de la boutique', accelerator: 'Alt+Home', click: () => ouvrirInstance() },
                { label: 'Adresse de la boutique…', click: () => afficherReglage() },
                { type: 'separator' },
                { label: 'Quitter', role: 'quit' },
            ],
        },
        {
            label: 'Navigation',
            submenu: [
                { label: 'Page précédente', accelerator: 'Alt+Left', click: () => fenetre.webContents.navigationHistory.canGoBack() && fenetre.webContents.navigationHistory.goBack() },
                { label: 'Page suivante', accelerator: 'Alt+Right', click: () => fenetre.webContents.navigationHistory.canGoForward() && fenetre.webContents.navigationHistory.goForward() },
                { label: 'Actualiser', accelerator: 'F5', click: () => fenetre.webContents.reload() },
            ],
        },
        {
            label: 'Affichage',
            submenu: [
                { label: 'Agrandir le texte', role: 'zoomIn' },
                { label: 'Réduire le texte', role: 'zoomOut' },
                { label: 'Taille normale', role: 'resetZoom' },
                { type: 'separator' },
                { label: 'Plein écran', role: 'togglefullscreen' },
            ],
        },
        {
            label: 'Édition',
            submenu: [
                { label: 'Annuler', role: 'undo' },
                { label: 'Rétablir', role: 'redo' },
                { type: 'separator' },
                { label: 'Couper', role: 'cut' },
                { label: 'Copier', role: 'copy' },
                { label: 'Coller', role: 'paste' },
                { label: 'Tout sélectionner', role: 'selectAll' },
            ],
        },
    ];
    Menu.setApplicationMenu(Menu.buildFromTemplate(modele));
}

function creerFenetre() {
    // Une fois installée, la fenêtre prend l'icône de l'exécutable ; en développement, celle du projet.
    const icone = app.isPackaged ? path.join(process.resourcesPath, 'icone.png') : path.join(__dirname, '..', 'assets', 'img', 'icone-512.png');
    fenetre = new BrowserWindow({
        width: 1280,
        height: 800,
        minWidth: 380,
        minHeight: 560,
        title: 'Dukani',
        backgroundColor: '#F5F6FA',
        icon: fs.existsSync(icone) ? icone : undefined,
        show: false,
        webPreferences: {
            preload: path.join(__dirname, 'prechargement.js'),
            contextIsolation: true,
            nodeIntegration: false,
            sandbox: true,
            webSecurity: true,
            spellcheck: false,
        },
    });
    fenetre.once('ready-to-show', () => fenetre.show());
    fenetre.on('closed', () => { fenetre = null; });

    const contenu = fenetre.webContents;

    // Navigation limitée à l'instance : tout autre lien part dans le navigateur du système.
    const filtrer = (evenement, url) => {
        if (dansInstance(url) || pageLocale(url)) {
            return;
        }
        evenement.preventDefault();
        ouvrirDehors(url);
    };
    contenu.on('will-navigate', filtrer);
    contenu.on('will-redirect', filtrer);

    // Fenêtre unique : un lien « nouvel onglet » de l'instance s'ouvre ici, un lien extérieur dans le navigateur.
    contenu.setWindowOpenHandler(({ url }) => {
        if (dansInstance(url)) {
            fenetre.loadURL(url).catch(() => {});
        } else {
            ouvrirDehors(url);
        }
        return { action: 'deny' };
    });

    // Serveur injoignable (coupure Internet, adresse fausse, certificat refusé) : écran clair plutôt qu'une page blanche.
    contenu.on('did-fail-load', (evenement, code, description, url, cadrePrincipal) => {
        if (!cadrePrincipal || code === -3 || pageLocale(url)) {   // -3 : navigation interrompue par une autre, pas une panne
            return;
        }
        afficherInjoignable(description + ' (' + code + ')');
    });
}

// ------------------------------------------------------------------ Messages des pages locales (prechargement.js)

/** N'accepte un message que s'il vient d'une page locale de l'enveloppe, jamais du site distant. */
function depuisPageLocale(evenement) {
    return evenement.senderFrame !== null && pageLocale(evenement.senderFrame.url);
}

ipcMain.handle('dukani:enregistrer', (evenement, saisie) => {
    if (!depuisPageLocale(evenement)) {
        return { ok: false, message: 'Demande refusée.' };
    }
    if (impose) {
        return { ok: false, message: 'L\'adresse est fixée par le fichier dukani.json placé à côté de l\'application.' };
    }
    const nouvelle = adresseValide(saisie);
    if (!nouvelle) {
        return { ok: false, message: 'Cette adresse n\'est pas valide. Exemple : https://boutique.exemple.com' };
    }
    try {
        enregistrerReglage(nouvelle);
    } catch (e) {
        return { ok: false, message: 'Le réglage n\'a pas pu être enregistré : ' + e.message };
    }
    ouvrirInstance();
    return { ok: true };
});

ipcMain.handle('dukani:reessayer', (evenement) => {
    if (depuisPageLocale(evenement)) {
        ouvrirInstance();
    }
});

ipcMain.handle('dukani:changer', (evenement) => {
    if (depuisPageLocale(evenement)) {
        afficherReglage();
    }
});

// ------------------------------------------------------------------ Démarrage

// Une seule fenêtre : relancer l'application ramène la fenêtre déjà ouverte au premier plan.
if (!app.requestSingleInstanceLock()) {
    app.quit();
} else {
    app.on('second-instance', () => {
        if (fenetre) {
            if (fenetre.isMinimized()) {
                fenetre.restore();
            }
            fenetre.focus();
        }
    });

    app.whenReady().then(() => {
        chargerReglage();

        // Appareil photo (photos d'articles, justificatifs) et position (point GPS d'une livraison) : pour l'instance
        // seulement, comme le prévoit son en-tête Permissions-Policy. Tout le reste est refusé.
        session.defaultSession.setPermissionRequestHandler((contenu, permission, repondre, details) => {
            const url = (details && details.requestingUrl) || contenu.getURL();
            repondre(dansInstance(url) && ['media', 'geolocation', 'clipboard-sanitized-write'].includes(permission));
        });

        creerMenu();
        creerFenetre();
        ouvrirInstance();
    });

    app.on('window-all-closed', () => app.quit());
}
