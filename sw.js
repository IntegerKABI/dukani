// Dukani — service worker (à la racine du site : sa portée couvre toute l'application).
//
// Ce qu'il garde en cache : la coque seulement — feuilles de style, scripts, logo, icônes (assets/) et la page de
// repli « hors connexion ». Rien d'autre.
// Ce qu'il ne garde JAMAIS : une page de l'application (elle contient les données d'une boutique : pas de fuite
// entre comptes sur un téléphone partagé), une réponse à un POST, une réponse JSON, un fichier déposé (page « fichier »).
//
// Stratégies : pages HTML → réseau d'abord, repli sur la page hors connexion si le réseau ne répond pas ;
//              assets/ → cache d'abord (chaque fichier porte ?v=<date de modification> : une nouvelle version = une
//              nouvelle adresse, donc jamais de fichier périmé).
// Les photos des carrousels (assets/img/carrousel/) ne sont PAS dans la coque : rien n'est téléchargé d'avance, une
// photo n'entre en cache que le jour où elle est affichée.
// Changer VERSION vide le cache de tous les appareils à leur prochaine visite (v2 : nouvelles couleurs, icônes redessinées —
// les PNG du manifeste n'ont pas de ?v=, seul le changement de version les renouvelle ; v3 : adresses propres, la page de
// repli n'est plus « ?page=hors-ligne » mais « hors-ligne »).
const VERSION = 'dukani-v3';
const HORS_LIGNE = './hors-ligne';
const COQUE = [
    'assets/css/app.css',
    'assets/js/app.js',
    'assets/img/logo.svg',
    'assets/img/logo-blanc.svg',
    'assets/img/icone.svg',
    'assets/img/icone-192.png',
];
const RACINE = new URL('./', self.location).pathname;

self.addEventListener('install', (ev) => {
    ev.waitUntil((async () => {
        const cache = await caches.open(VERSION);
        // La page de repli est demandée SANS cookie : elle est rendue hors session, sans rien d'un compte.
        const page = await fetch(new Request(HORS_LIGNE, { credentials: 'omit', cache: 'reload' }));
        if (page.ok) await cache.put(HORS_LIGNE, page);
        await Promise.all(COQUE.map(async (chemin) => {
            try {
                const reponse = await fetch(new Request(chemin, { cache: 'reload' }));
                if (reponse.ok) await cache.put(chemin, reponse);
            } catch (e) { /* fichier absent ou réseau coupé : il sera mis en cache à son premier chargement */ }
        }));
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', (ev) => {
    ev.waitUntil((async () => {
        const noms = await caches.keys();
        await Promise.all(noms.filter((nom) => nom !== VERSION).map((nom) => caches.delete(nom)));
        await self.clients.claim();
    })());
});

async function ressource(requete) {
    const cache = await caches.open(VERSION);
    const gardee = await cache.match(requete);
    if (gardee) return gardee;
    try {
        const reponse = await fetch(requete);
        if (reponse.ok && reponse.type === 'basic') {
            // Une seule version de chaque fichier : les précédentes (autre ?v=) sont retirées.
            const chemin = new URL(requete.url).pathname;
            const cles = await cache.keys();
            await Promise.all(cles.filter((cle) => new URL(cle.url).pathname === chemin).map((cle) => cache.delete(cle)));
            await cache.put(requete, reponse.clone());
        }
        return reponse;
    } catch (erreur) {
        const secours = await cache.match(requete, { ignoreSearch: true });
        if (secours) return secours;
        throw erreur;
    }
}

async function page(requete) {
    try {
        return await fetch(requete);   // jamais mise en cache
    } catch (erreur) {
        const cache = await caches.open(VERSION);
        return (await cache.match(HORS_LIGNE))
            || new Response('Hors connexion. Réessayez quand Internet revient.', { status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
    }
}

self.addEventListener('fetch', (ev) => {
    const requete = ev.request;
    if (requete.method !== 'GET') return;                                  // POST : toujours le réseau, jamais de cache
    const adresse = new URL(requete.url);
    if (adresse.origin !== self.location.origin || !adresse.pathname.startsWith(RACINE)) return;
    if (adresse.pathname.startsWith(RACINE + 'assets/')) {
        ev.respondWith(ressource(requete));
    } else if (requete.mode === 'navigate') {
        ev.respondWith(page(requete));
    }
    // Tout le reste (JSON, fichiers déposés, manifeste) : le navigateur fait comme sans service worker.
});
