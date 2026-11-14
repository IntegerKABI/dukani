// Dukani — comportements communs à toutes les pages. Aucune dépendance ; tout est piloté par des attributs data-*
// (la CSP interdit les scripts et les styles en ligne). Référence : docs/DESIGN.md, démonstration : page « guide ».
// Un script propre à un module va dans assets/js/<module>.js (chargé automatiquement) et s'appuie sur window.Dukani.
(() => {
    'use strict';

    const racine = document.documentElement;
    // Racine du site (dossier d'index.php), déduite de l'adresse de ce fichier : …/assets/js/app.js → …/
    const BASE = document.currentScript ? new URL('../../', document.currentScript.src).pathname : '/';
    const $ = (selecteur, contexte = document) => contexte.querySelector(selecteur);
    const $$ = (selecteur, contexte = document) => Array.from(contexte.querySelectorAll(selecteur));

    // ------------------------------------------------------------------ Montants (mêmes règles que argent() côté PHP)
    const SYMBOLES = { USD: '$', CDF: 'FC' };

    /** argent(1250.5, 'USD') → « 1 250,50 $ » ; argent(35000, 'CDF') → « 35 000 FC » (francs sans décimales). */
    function argent(montant, devise = 'USD') {
        const n = Number(montant) || 0;
        const decimales = (devise === 'CDF' || Math.abs(n - Math.round(n)) < 0.005) ? 0 : 2;
        const [entier, fraction] = Math.abs(n).toFixed(decimales).split('.');
        const groupe = entier.replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
        return (n < 0 && Number(Math.abs(n).toFixed(decimales)) !== 0 ? '-' : '') + groupe + (fraction ? ',' + fraction : '') + ' ' + (SYMBOLES[devise] || devise);
    }

    /** Montant saisi (« 1 250,50 », « 1250.5 ») → nombre ; 0 si la saisie n'est pas un nombre. */
    function nombre(saisie) {
        let texte = String(saisie == null ? '' : saisie).replace(/[\s  ']/g, '');
        texte = (texte.split(',').length === 2 && !texte.includes('.')) ? texte.replace(',', '.') : texte.replace(/,/g, '');
        const n = Number(texte);
        return texte !== '' && Number.isFinite(n) ? n : 0;
    }

    /** Adresse propre d'une page, comme url() côté PHP : Dukani.url('vente', { id: 3 }) → « /…/vente/3 ». */
    const url = (page, params = {}) => {
        const reste = { ...params };
        let chemin = page === 'accueil' ? '' : page;
        if (chemin && /^[1-9]\d{0,9}$/.test(String(reste.id ?? ''))) {
            chemin += '/' + reste.id;
            delete reste.id;
        }
        const requete = new URLSearchParams(reste).toString();
        return BASE + chemin + (requete ? '?' + requete : '');
    };

    // ------------------------------------------------------------------ Petites icônes créées côté client
    const TRACES = {
        fermer: 'm6 6 12 12M18 6 6 18',
        succes: 'M3.5 12a8.5 8.5 0 1 0 17 0 8.5 8.5 0 0 0-17 0m4.7.3 2.6 2.6 5-5.4',
        erreur: 'M3.5 12a8.5 8.5 0 1 0 17 0 8.5 8.5 0 0 0-17 0M9 9l6 6m0-6-6 6',
        info: 'M3.5 12a8.5 8.5 0 1 0 17 0 8.5 8.5 0 0 0-17 0M12 11v5.5m0-8.7v.1',
        alerte: 'M12 4 2.8 19.5h18.4L12 4Zm0 6v4.5m0 2.4v.1',
    };
    function icone(nom, taille = 20) {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        const attributs = { class: 'icone', width: taille, height: taille, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor',
                            'stroke-width': 1.8, 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true' };
        Object.entries(attributs).forEach(([cle, valeur]) => svg.setAttribute(cle, valeur));
        const trace = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        trace.setAttribute('d', TRACES[nom] || TRACES.info);
        svg.appendChild(trace);
        return svg;
    }
    function element(balise, classe, texte) {
        const el = document.createElement(balise);
        if (classe) el.className = classe;
        if (texte != null) el.textContent = texte;
        return el;
    }

    // ------------------------------------------------------------------ Flashs (notifications du haut de page)
    function fermerFlash(flash) {
        flash.classList.add('flash-sortie');
        setTimeout(() => flash.remove(), 260);
    }
    function programmerFlash(flash) {
        // Succès et informations se referment seuls ; erreurs et alertes restent jusqu'à la croix.
        if (flash.classList.contains('flash-succes') || flash.classList.contains('flash-info')) {
            setTimeout(() => { if (flash.isConnected && !flash.matches(':hover, :focus-within')) fermerFlash(flash); }, 8000);
        }
    }
    /** Dukani.flash('succes' | 'erreur' | 'info' | 'alerte', 'Texte') : ajoute une notification sans recharger la page. */
    function flash(type, message) {
        let zone = $('[data-flashs]');
        if (!zone) {
            zone = element('div', 'flashs');
            zone.dataset.flashs = '';
            zone.setAttribute('role', 'status');
            const parent = $('.page') || $('main') || document.body;
            parent.prepend(zone);
        }
        const bloc = element('div', 'flash flash-' + type);
        const corps = element('div', 'flash-corps');
        corps.appendChild(element('p', '', message));
        const croix = element('button', 'flash-fermer');
        croix.type = 'button';
        croix.dataset.fermerFlash = '';
        croix.setAttribute('aria-label', 'Fermer');
        croix.appendChild(icone('fermer', 18));
        bloc.append(icone(type === 'erreur' ? 'erreur' : type), corps, croix);
        zone.appendChild(bloc);
        programmerFlash(bloc);
        bloc.scrollIntoView({ block: 'nearest' });
        return bloc;
    }

    // ------------------------------------------------------------------ Fenêtres modales (<dialog class="modale">)
    function cibleModale(cible) {
        return typeof cible === 'string' ? $(cible) : cible;
    }
    /** Dukani.modale('#id') ou Dukani.modale(element) : ouvre la fenêtre. */
    function modale(cible) {
        const fenetre = cibleModale(cible);
        if (!fenetre) return null;
        if (typeof fenetre.showModal === 'function') {
            if (!fenetre.open) fenetre.showModal();
        } else {
            fenetre.setAttribute('open', '');   // très vieux navigateur : fenêtre affichée dans la page
        }
        return fenetre;
    }
    function fermerModale(cible) {
        const fenetre = cibleModale(cible);
        if (!fenetre) return;
        if (typeof fenetre.close === 'function') fenetre.close(); else fenetre.removeAttribute('open');
    }

    let fenetreConfirmation = null;
    /**
     * Dukani.confirmer('Annuler cette vente ?', { libelle: 'Annuler la vente', danger: true }) → Promise<boolean>.
     * Utilisé par data-confirmer ; disponible pour les scripts de module.
     */
    function confirmer(texte, options = {}) {
        if (typeof HTMLDialogElement === 'undefined') return Promise.resolve(window.confirm(texte));
        if (!fenetreConfirmation) {
            const f = element('dialog', 'modale');
            f.setAttribute('role', 'alertdialog');
            f.setAttribute('aria-labelledby', 'confirmation-titre');
            const tete = element('div', 'modale-tete');
            const titre = element('h2', '', 'Confirmer');
            titre.id = 'confirmation-titre';
            tete.appendChild(titre);
            const corps = element('div', 'modale-corps');
            corps.appendChild(element('p'));
            const pied = element('div', 'modale-pied');
            const non = element('button', 'bouton bouton-contour', 'Retour');
            non.type = 'button';
            non.value = 'non';
            const oui = element('button', 'bouton', 'Confirmer');
            oui.type = 'button';
            oui.value = 'oui';
            pied.append(non, oui);
            f.append(tete, corps, pied);
            document.body.appendChild(f);
            [non, oui].forEach((b) => b.addEventListener('click', () => f.close(b.value)));
            fenetreConfirmation = f;
        }
        const f = fenetreConfirmation;
        $('.modale-corps p', f).textContent = texte;
        const oui = $('button[value="oui"]', f);
        oui.textContent = options.libelle || 'Confirmer';
        oui.classList.toggle('bouton-danger', !!options.danger);
        f.returnValue = 'non';
        return new Promise((resoudre) => {
            f.addEventListener('close', () => resoudre(f.returnValue === 'oui'), { once: true });
            f.showModal();
            $('button[value="non"]', f).focus();   // l'action sûre a le focus : Entrée n'efface rien par mégarde
        });
    }
    // Bouton de confirmation rouge si l'action l'est : attribut data-confirmer-danger, ou bouton / lien de classe danger.
    const optionsConfirmation = (el, bouton = null) => ({
        libelle: el.dataset.confirmerLibelle,
        danger: [el, bouton].some((x) => x && (x.hasAttribute('data-confirmer-danger') || x.classList.contains('bouton-danger') || x.classList.contains('lien-danger'))),
    });

    // ------------------------------------------------------------------ Tiroir de menu (téléphone)
    let focusAvantTiroir = null;
    function tiroir(ouvert) {
        if (racine.classList.contains('tiroir-ouvert') === ouvert) return;
        racine.classList.toggle('tiroir-ouvert', ouvert);
        $$('[data-tiroir]').forEach((b) => b.setAttribute('aria-expanded', String(ouvert)));
        if (ouvert) {
            focusAvantTiroir = document.activeElement;
            const premier = $('.lateral a, .lateral button');
            if (premier) premier.focus({ preventScroll: true });
        } else if (focusAvantTiroir && focusAvantTiroir.isConnected) {
            focusAvantTiroir.focus({ preventScroll: true });
        }
    }

    // ------------------------------------------------------------------ Indicateur de chargement et anti double-envoi
    const formulairesVerrouilles = new Set();
    let minuterieChargement = 0;
    function demarrerChargement() {
        racine.classList.add('chargement-actif');
        clearTimeout(minuterieChargement);
        // Si la « page suivante » était en fait un fichier à télécharger, la page reste : la barre se retire seule.
        minuterieChargement = setTimeout(() => racine.classList.remove('chargement-actif'), 15000);
    }
    function liberer() {
        racine.classList.remove('chargement-actif');
        clearTimeout(minuterieChargement);
        $$('.en-cours').forEach((b) => { b.classList.remove('en-cours'); b.removeAttribute('aria-busy'); });
        $$('[data-bloque]').forEach((b) => { b.disabled = false; b.removeAttribute('data-bloque'); });
        formulairesVerrouilles.clear();
    }
    function boutonsEnvoi(form) {
        const dehors = form.id ? $$('[form="' + form.id + '"]') : [];
        return $$('button, input[type="submit"]', form).concat(dehors).filter((b) => b.type === 'submit');
    }
    function verrouiller(form, bouton) {
        formulairesVerrouilles.add(form);
        const cible = bouton || boutonsEnvoi(form)[0];
        if (cible) {
            cible.classList.add('en-cours');
            cible.setAttribute('aria-busy', 'true');
        }
        // Après l'envoi seulement : un bouton désactivé trop tôt ne transmettrait plus son name/value.
        setTimeout(() => boutonsEnvoi(form).forEach((b) => {
            if (!b.disabled) { b.disabled = true; b.dataset.bloque = ''; }
        }), 0);
    }
    function deverrouiller(form) {
        formulairesVerrouilles.delete(form);
        boutonsEnvoi(form).forEach((b) => {
            b.classList.remove('en-cours');
            b.removeAttribute('aria-busy');
            if (b.hasAttribute('data-bloque')) { b.disabled = false; b.removeAttribute('data-bloque'); }
        });
    }
    function soumettre(form, bouton) {
        if (typeof form.requestSubmit === 'function') form.requestSubmit(bouton && bouton.form === form ? bouton : undefined);
        else form.submit();
    }

    // ------------------------------------------------------------------ Connexion Internet
    const MESSAGE_HORS_LIGNE = 'Hors connexion : vous pouvez préparer un brouillon, la validation attendra le retour d\'Internet.';
    function majConnexion() {
        const horsLigne = navigator.onLine === false;
        racine.classList.toggle('est-hors-ligne', horsLigne);
        $$('[data-hors-ligne]').forEach((bandeau) => { bandeau.hidden = !horsLigne; });
        $$('[data-en-ligne]').forEach((el) => {
            if (horsLigne) {
                if (el.matches('a')) { el.setAttribute('aria-disabled', 'true'); return; }
                if (!el.disabled) { el.disabled = true; el.dataset.coupe = ''; el.title = 'Indisponible hors connexion'; }
            } else if (el.matches('a')) {
                el.removeAttribute('aria-disabled');
            } else if (el.hasAttribute('data-coupe')) {
                el.disabled = false;
                el.removeAttribute('data-coupe');
                el.removeAttribute('title');
            }
        });
    }

    // ------------------------------------------------------------------ Brouillons enregistrés sur l'appareil
    // <form data-brouillon="cle"> : la saisie est gardée dans localStorage à chaque modification et restaurée au retour.
    // La clé est rangée par compte (data-portee sur <body>) : pas de mélange entre comptes sur un téléphone partagé.
    // Jamais enregistrés : mots de passe, fichiers, champs cachés (jetons) sauf ceux marqués data-brouillon-garde,
    // et tout champ (ou bloc) marqué data-sans-brouillon.
    const stockage = (() => {
        try { const s = window.localStorage; s.setItem('dukani:essai', '1'); s.removeItem('dukani:essai'); return s; } catch (e) { return null; }
    })();
    const cleBrouillon = (cle) => 'dukani:brouillon:' + (document.body.dataset.portee || 'public') + ':' + cle;
    const TYPES_EXCLUS = ['password', 'file', 'submit', 'button', 'reset', 'image'];
    function champsBrouillon(form) {
        return Array.from(form.elements).filter((c) => c.name && !TYPES_EXCLUS.includes(c.type) && c.tagName !== 'FIELDSET' && c.tagName !== 'OUTPUT'
            && (c.type !== 'hidden' || c.hasAttribute('data-brouillon-garde')) && !c.closest('[data-sans-brouillon]'));
    }
    function lireBrouillon(cle) {
        if (!stockage) return null;
        try { return JSON.parse(stockage.getItem(cleBrouillon(cle)) || 'null'); } catch (e) { return null; }
    }
    function effacerBrouillon(cle) {
        if (stockage) stockage.removeItem(cleBrouillon(cle));
    }
    function heureBrouillon(horodatage) {
        const date = new Date(horodatage);
        const heure = date.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
        return date.toDateString() === new Date().toDateString() ? heure : date.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit' }) + ' à ' + heure;
    }
    function initBrouillon(form) {
        const cle = form.dataset.brouillon;
        if (!cle || !stockage) return;
        let etat = $('[data-brouillon-etat]', form);
        if (!etat) {
            etat = element('p', 'brouillon-etat');
            etat.dataset.brouillonEtat = '';
            form.prepend(etat);
        }
        etat.setAttribute('role', 'status');
        etat.hidden = true;
        const afficher = (texte) => {
            etat.textContent = '';
            const effacer = element('button', 'lien', 'Effacer');
            effacer.type = 'button';
            effacer.dataset.brouillonEffacer = '';
            etat.append(element('span', '', texte), effacer);
            etat.hidden = false;
        };
        const enregistrer = () => {
            const champs = champsBrouillon(form).map((c) => ({
                n: c.name,
                v: c.type === 'select-multiple' ? Array.from(c.selectedOptions).map((o) => o.value) : c.value,
                ...(c.type === 'checkbox' || c.type === 'radio' ? { k: c.checked } : {}),
            }));
            const donnees = { d: Date.now(), c: champs, l: $$('[data-lignes]', form).map((bloc) => $$('[data-ligne]', bloc).length) };
            try {
                stockage.setItem(cleBrouillon(cle), JSON.stringify(donnees));
                afficher('Brouillon enregistré sur cet appareil · ' + heureBrouillon(donnees.d));
            } catch (e) { /* stockage plein : la saisie reste dans la page */ }
        };
        let minuterie = 0;
        let restauration = false;   // pendant la remise des valeurs, rien n'est réenregistré
        const planifier = () => { if (restauration) return; clearTimeout(minuterie); minuterie = setTimeout(enregistrer, 400); };
        form.addEventListener('input', planifier);
        form.addEventListener('change', planifier);
        form.addEventListener('dukani:lignes', planifier);
        // La page peut disparaître avant la fin du délai (changement d'onglet, téléphone verrouillé).
        document.addEventListener('visibilitychange', () => { if (document.hidden && minuterie) { clearTimeout(minuterie); minuterie = 0; enregistrer(); } });
        etat.addEventListener('click', (ev) => {
            if (!ev.target.closest('[data-brouillon-effacer]')) return;
            confirmer('Effacer le brouillon et vider le formulaire ?', { libelle: 'Effacer', danger: true }).then((oui) => {
                if (!oui) return;
                clearTimeout(minuterie);
                effacerBrouillon(cle);
                location.reload();
            });
        });

        const garde = lireBrouillon(cle);
        if (!garde || !Array.isArray(garde.c)) return;
        restauration = true;
        // Les lignes de saisie (assets/js/lignes.js) sont recréées avant d'y remettre les valeurs.
        $$('[data-lignes]', form).forEach((bloc, i) => {
            const voulu = (garde.l || [])[i] || 0;
            while (window.Dukani.lignes && $$('[data-ligne]', bloc).length < voulu) window.Dukani.lignes.ajouter(bloc);
        });
        const files = {};
        garde.c.forEach((c) => { (files[c.n] = files[c.n] || []).push(c); });
        champsBrouillon(form).forEach((champ) => {
            const file = files[champ.name];
            if (!file) return;
            if (champ.type === 'checkbox' || champ.type === 'radio') {
                const trouve = file.find((c) => c.v === champ.value);
                if (trouve) champ.checked = !!trouve.k;
            } else if (file.length) {
                const c = file.shift();
                if (champ.type === 'select-multiple') Array.from(champ.options).forEach((o) => { o.selected = Array.isArray(c.v) && c.v.includes(o.value); });
                else champ.value = c.v;
            }
        });
        afficher('Brouillon restauré · enregistré à ' + heureBrouillon(garde.d));
        form.dispatchEvent(new CustomEvent('dukani:brouillon-restaure', { bubbles: true }));
        restauration = false;
    }

    // ------------------------------------------------------------------ Filtre instantané d'un tableau ou d'une liste
    const normaliser = (texte) => texte.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    function filtrer(champ) {
        const cible = $(champ.dataset.filtre);
        if (!cible) return;
        const lignes = cible.matches('table') ? $$('tbody > tr', cible) : (cible.querySelector('[data-filtrable]') ? $$('[data-filtrable]', cible) : Array.from(cible.children));
        const mots = normaliser(champ.value).split(/\s+/).filter(Boolean);
        let visibles = 0;
        lignes.forEach((ligne) => {
            if (ligne.hasAttribute('data-filtre-vide')) return;
            const garde = mots.every((mot) => normaliser(ligne.textContent).includes(mot));
            ligne.hidden = !garde;
            if (garde) visibles++;
        });
        const vide = $('[data-filtre-vide]', cible) || $('[data-filtre-vide="' + champ.dataset.filtre + '"]');
        if (vide) vide.hidden = visibles > 0;
    }

    // ------------------------------------------------------------------ Aperçu d'une photo choisie
    function apercu(champ) {
        const fichier = champ.files && champ.files[0];
        const zone = champ.closest('.depot');
        const image = champ.dataset.apercu ? $(champ.dataset.apercu) : (zone && $('.depot-apercu', zone));
        const nom = zone && $('[data-depot-nom]', zone);
        const maximum = Number(champ.dataset.tailleMax) || 0;
        if (fichier && maximum && fichier.size > maximum) {
            champ.value = '';
            flash('erreur', 'Ce fichier est trop lourd (' + (fichier.size / 1048576).toFixed(1).replace('.', ',') + ' Mo). Maximum : '
                + (maximum / 1048576).toFixed(0) + ' Mo.');
            return apercu(champ);
        }
        if (nom) {
            if (nom.dataset.defaut === undefined) nom.dataset.defaut = nom.textContent;
            nom.textContent = fichier ? fichier.name + ' · ' + (fichier.size < 1048576 ? Math.max(1, Math.round(fichier.size / 1024)) + ' Ko' : (fichier.size / 1048576).toFixed(1).replace('.', ',') + ' Mo') : nom.dataset.defaut;
        }
        if (!image) return;
        if (image.dataset.adresse) URL.revokeObjectURL(image.dataset.adresse);
        if (fichier && fichier.type.startsWith('image/')) {
            image.dataset.adresse = URL.createObjectURL(fichier);   // blob: autorisé par la CSP (img-src)
            image.src = image.dataset.adresse;
            image.hidden = false;
        } else if (image.dataset.adresse) {
            delete image.dataset.adresse;
            image.removeAttribute('src');
            image.hidden = true;
        }
    }

    // ------------------------------------------------------------------ Menu des pages publiques (téléphone)
    function menuSite(ouvert) {
        const tete = $('[data-site-tete]');
        if (!tete || tete.classList.contains('menu-ouvert') === ouvert) return;
        tete.classList.toggle('menu-ouvert', ouvert);
        $$('[data-menu-site]').forEach((b) => {
            b.setAttribute('aria-expanded', String(ouvert));
            b.setAttribute('aria-label', ouvert ? 'Fermer le menu' : 'Ouvrir le menu');
        });
    }

    // ------------------------------------------------------------------ Carrousel (<section data-carrousel>)
    // Le HTML vient du partiel _carrousel : sans script, la première diapositive reste affichée, commandes masquées.
    // Ici : commandes, défilement automatique (data-carrousel="secondes"), clavier, glissement du doigt.
    // Le défilement s'arrête au survol, quand le focus est dans le carrousel, quand l'onglet est caché, et pour de bon
    // avec le bouton d'arrêt ; il ne démarre pas si la personne a demandé moins d'animations ou d'économiser ses données.
    function initCarrousel(bloc) {
        const diapos = $$('[data-carrousel-diapo]', bloc);
        const commandes = $('[data-carrousel-commandes]', bloc);
        const piste = $('[data-carrousel-piste]', bloc);
        if (diapos.length < 2 || !commandes || !piste) return;
        const puces = $$('[data-carrousel-puce]', bloc);
        const boutonArret = $('[data-carrousel-pause]', bloc);
        const econome = !!(navigator.connection && navigator.connection.saveData);
        const sansAnimation = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const delai = Math.max(3, Number(bloc.dataset.carrousel) || 6) * 1000;
        let courant = Math.max(0, diapos.findIndex((d) => d.classList.contains('actif')));
        let arret = sansAnimation || econome;   // arrêt durable
        let survol = false;
        let minuterie = 0;
        // Temps restant avant la diapositive suivante : une pause (survol, focus) le fige, la reprise repart de là,
        // comme la barre de progression de la puce active (app.css), qui reste ainsi juste.
        let reste = delai;
        let depuis = 0;     // instant du dernier départ de la minuterie, 0 quand elle ne tourne pas
        let sortie = 0;     // minuterie qui retire la diapositive sortante après le fondu
        // Durée du fondu lue dans app.css (--fondu) : la diapositive sortante reste dessous exactement ce temps-là.
        const fondu = sansAnimation ? 0 : (parseFloat(getComputedStyle(bloc).getPropertyValue('--fondu')) || 0.9) * 1000;
        bloc.style.setProperty('--delai', delai + 'ms');
        if (!sansAnimation) bloc.classList.add('carrousel-vivant');

        // La photo suivante est demandée un peu avant son tour : le fondu ne s'ouvre pas sur un cadre vide.
        const precharger = (i) => { const image = $('img[loading="lazy"]', diapos[i]); if (image && !econome) image.loading = 'eager'; };
        function programmer(nouvelle = false) {
            clearTimeout(minuterie);
            if (nouvelle) reste = delai;
            else if (depuis) reste = Math.max(0, reste - (performance.now() - depuis));
            depuis = 0;
            const tourne = !arret && !survol && !bloc.contains(document.activeElement) && !document.hidden;
            bloc.classList.toggle('carrousel-defile', !arret);
            bloc.classList.toggle('carrousel-attente', !tourne);
            // Diapositive annoncée par le lecteur d'écran seulement quand c'est la personne qui la change.
            piste.setAttribute('aria-live', tourne ? 'off' : 'polite');
            if (tourne) { depuis = performance.now(); minuterie = setTimeout(() => montrer(courant + 1, 1), reste); }
        }
        // sens : 1 en avançant, -1 en reculant ; par défaut, celui du plus court chemin vers la diapositive demandée.
        function montrer(indice, sens) {
            const n = (indice + diapos.length) % diapos.length;
            if (n !== courant) {
                bloc.dataset.sens = (sens || (n > courant ? 1 : -1)) > 0 ? 'suivant' : 'precedent';
                bloc.classList.add('carrousel-anime');   // à partir d'ici, les diapositives entrent et sortent en fondu (app.css)
                clearTimeout(sortie);
                diapos.forEach((d) => d.classList.remove('sortant'));   // clics rapides : une seule diapositive sous la nouvelle
                const quittee = diapos[courant];
                quittee.classList.remove('actif');
                if (fondu) {
                    quittee.classList.add('sortant');
                    sortie = setTimeout(() => quittee.classList.remove('sortant'), fondu);
                }
                diapos[n].classList.add('actif');
                puces.forEach((p, i) => { if (i === n) p.setAttribute('aria-current', 'true'); else p.removeAttribute('aria-current'); });
                courant = n;
                precharger((n + 1) % diapos.length);
                programmer(true);
                return;
            }
            programmer();
        }
        function afficherArret() {
            if (!boutonArret) return;
            boutonArret.setAttribute('aria-label', arret ? 'Lancer le défilement automatique' : 'Arrêter le défilement automatique');
            $$('[data-carrousel-icone]', boutonArret).forEach((i) => { i.hidden = (i.dataset.carrouselIcone === 'pause') === arret; });
        }

        commandes.addEventListener('click', (ev) => {
            const cible = ev.target instanceof Element ? ev.target.closest('button') : null;
            if (!cible) return;
            if (cible.hasAttribute('data-carrousel-precedent')) montrer(courant - 1, -1);
            else if (cible.hasAttribute('data-carrousel-suivant')) montrer(courant + 1, 1);
            else if (cible.hasAttribute('data-carrousel-puce')) montrer(puces.indexOf(cible));
            else if (cible === boutonArret) { arret = !arret; afficherArret(); programmer(true); }   // reprise : un tour complet
        });
        bloc.addEventListener('keydown', (ev) => {
            if (ev.target instanceof Element && ev.target.matches('input, select, textarea')) return;
            const vers = { ArrowLeft: courant - 1, ArrowRight: courant + 1, Home: 0, End: diapos.length - 1 }[ev.key];
            if (vers === undefined || ev.altKey || ev.ctrlKey || ev.metaKey) return;
            ev.preventDefault();
            montrer(vers, { ArrowLeft: -1, ArrowRight: 1 }[ev.key]);
        });
        // Glissement du doigt : horizontal et d'au moins 40 px (touch-action: pan-y laisse la page défiler de haut en bas).
        let depart = null;
        bloc.addEventListener('pointerdown', (ev) => { depart = ev.pointerType === 'mouse' ? null : { x: ev.clientX, y: ev.clientY }; });
        bloc.addEventListener('pointercancel', () => { depart = null; });
        bloc.addEventListener('pointerup', (ev) => {
            if (!depart) return;
            const dx = ev.clientX - depart.x;
            const dy = ev.clientY - depart.y;
            depart = null;
            if (Math.abs(dx) >= 40 && Math.abs(dx) > Math.abs(dy) * 1.5) montrer(courant + (dx < 0 ? 1 : -1), dx < 0 ? 1 : -1);
        });
        bloc.addEventListener('pointerenter', (ev) => { if (ev.pointerType === 'mouse') { survol = true; programmer(); } });
        bloc.addEventListener('pointerleave', () => { if (survol) { survol = false; programmer(); } });
        bloc.addEventListener('focusin', () => programmer());
        bloc.addEventListener('focusout', () => setTimeout(programmer, 0));   // après le déplacement du focus
        document.addEventListener('visibilitychange', () => programmer());

        commandes.hidden = false;
        afficherArret();
        programmer();
        // La deuxième photo attend que la page ait fini de charger : elle ne dispute pas le réseau à la première.
        if (document.readyState === 'complete') precharger((courant + 1) % diapos.length);
        else window.addEventListener('load', () => precharger((courant + 1) % diapos.length), { once: true });
    }

    // ------------------------------------------------------------------ Écouteurs délégués
    document.addEventListener('click', (ev) => {
        const cible = ev.target instanceof Element ? ev.target : null;
        if (!cible) return;

        // Tiroir de menu.
        const bascule = cible.closest('[data-tiroir]');
        if (bascule) { ev.preventDefault(); tiroir(!racine.classList.contains('tiroir-ouvert')); return; }
        if (cible.closest('[data-tiroir-fermer]')) { ev.preventDefault(); tiroir(false); return; }

        // Menu des pages publiques : le bouton l'ouvre et le referme ; un lien choisi ou un clic ailleurs le referme.
        const menu = cible.closest('[data-menu-site]');
        if (menu) { ev.preventDefault(); menuSite(menu.getAttribute('aria-expanded') !== 'true'); return; }
        if (!cible.closest('[data-site-tete]') || cible.closest('.site-nav a')) menuSite(false);

        // Fenêtres modales.
        const ouvreur = cible.closest('[data-ouvrir]');
        if (ouvreur) { ev.preventDefault(); modale(ouvreur.dataset.ouvrir); return; }
        const fermeur = cible.closest('[data-fermer]');
        if (fermeur) { ev.preventDefault(); fermerModale(fermeur.closest('dialog')); return; }
        if (cible.matches('dialog.modale')) {   // toucher le voile autour de la fenêtre la referme
            const cadre = cible.getBoundingClientRect();
            const dehors = ev.clientX < cadre.left || ev.clientX > cadre.right || ev.clientY < cadre.top || ev.clientY > cadre.bottom;
            if (dehors && cible !== fenetreConfirmation) cible.close();
            return;
        }

        const croix = cible.closest('[data-fermer-flash]');
        if (croix) { fermerFlash(croix.closest('.flash')); return; }

        const oeil = cible.closest('[data-voir-mdp]');
        if (oeil) {
            const champ = $('input', oeil.closest('.champ-secret') || oeil.parentElement);
            const visible = champ.type === 'text';
            champ.type = visible ? 'password' : 'text';
            oeil.setAttribute('aria-pressed', String(!visible));
            oeil.setAttribute('aria-label', visible ? 'Afficher le mot de passe' : 'Masquer le mot de passe');
            return;
        }

        if (cible.closest('[data-imprimer]')) { ev.preventDefault(); window.print(); return; }

        // Liens : hors ligne, confirmation, indicateur de chargement.
        const lien = cible.closest('a[href]');
        if (!lien || ev.defaultPrevented) return;
        if (lien.getAttribute('aria-disabled') === 'true') { ev.preventDefault(); return; }
        if (lien.dataset.confirmer && !lien.dataset.confirme) {
            ev.preventDefault();
            confirmer(lien.dataset.confirmer, optionsConfirmation(lien)).then((oui) => {
                if (!oui) return;
                lien.dataset.confirme = '1';
                lien.click();
                delete lien.dataset.confirme;
            });
            return;
        }
        if (ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) return;
        if ((lien.target && lien.target !== '_self') || lien.hasAttribute('download') || lien.hasAttribute('data-sans-chargement')) return;
        const adresse = new URL(lien.href, location.href);
        if (adresse.origin !== location.origin || !/^https?:$/.test(adresse.protocol)) return;
        if (adresse.pathname === location.pathname && adresse.search === location.search && adresse.hash) return;   // ancre de la page
        if (navigator.onLine !== false) demarrerChargement();
    });

    // Envoi d'un formulaire : confirmation éventuelle, refus hors connexion, puis verrou contre le double envoi.
    // (Le serveur refuse lui aussi un second envoi grâce au jeton d'opération : ce verrou n'est que le premier rempart.)
    document.addEventListener('submit', (ev) => {
        const form = ev.target;
        if (!(form instanceof HTMLFormElement) || (form.getAttribute('method') || '').toLowerCase() === 'dialog') return;
        const bouton = ev.submitter || null;

        const source = bouton && bouton.dataset.confirmer ? bouton : (form.dataset.confirmer ? form : null);
        if (source && !form.dataset.confirme) {
            ev.preventDefault();
            confirmer(source.dataset.confirmer, optionsConfirmation(source, bouton)).then((oui) => {
                if (!oui) return;
                form.dataset.confirme = '1';
                soumettre(form, bouton);
            });
            return;
        }
        delete form.dataset.confirme;
        if (ev.defaultPrevented) return;   // un script de module a pris l'envoi en charge

        const methode = (form.getAttribute('method') || 'get').toLowerCase();
        if (navigator.onLine === false && methode === 'post') {
            ev.preventDefault();
            flash('alerte', MESSAGE_HORS_LIGNE);
            return;
        }
        if (form.hasAttribute('data-sans-blocage')) return;
        if (formulairesVerrouilles.has(form)) { ev.preventDefault(); return; }
        verrouiller(form, bouton);
        const cible = (bouton && bouton.getAttribute('formtarget')) || form.target;
        if ((cible && cible !== '_self') || form.hasAttribute('data-telechargement')) {
            setTimeout(() => deverrouiller(form), 3000);   // la page reste affichée (nouvel onglet, fichier téléchargé)
        } else {
            demarrerChargement();
        }
    });

    document.addEventListener('input', (ev) => {
        if (ev.target instanceof Element && ev.target.matches('[data-filtre]')) filtrer(ev.target);
    });
    document.addEventListener('change', (ev) => {
        const champ = ev.target;
        if (!(champ instanceof Element)) return;
        if (champ.matches('input[type="file"][data-apercu]')) apercu(champ);
        // Liste déroulante de filtre : la liste se recharge dès qu'on choisit.
        if (champ.matches('[data-envoi-auto]') && champ.form) soumettre(champ.form);
    });
    document.addEventListener('keydown', (ev) => {
        if (ev.key === 'Escape' && racine.classList.contains('tiroir-ouvert')) tiroir(false);
        if (ev.key === 'Escape') menuSite(false);
    });

    window.addEventListener('pageshow', (ev) => { if (ev.persisted) { liberer(); majConnexion(); } });
    window.addEventListener('online', majConnexion);
    window.addEventListener('offline', majConnexion);

    // ------------------------------------------------------------------ Utilitaires offerts aux scripts de module
    window.Dukani = {
        base: BASE, url, argent, nombre, flash, modale, fermerModale, confirmer,
        enLigne: () => navigator.onLine !== false,
        brouillon: { effacer: effacerBrouillon },
        /** Remet un formulaire en état d'être envoyé (après un envoi pris en charge par fetch, par exemple). */
        deverrouiller,
    };

    // ------------------------------------------------------------------ Mise en route
    function demarrer() {
        const barre = element('div', 'chargement');
        barre.setAttribute('aria-hidden', 'true');
        document.body.appendChild(barre);

        // Brouillons que le serveur demande d'oublier (envoi réussi) : data-brouillon-efface="cle1 cle2".
        $$('[data-brouillon-efface]').forEach((el) => el.dataset.brouillonEfface.split(/\s+/).filter(Boolean).forEach(effacerBrouillon));
        $$('form[data-brouillon]').forEach(initBrouillon);

        $$('[data-flashs] .flash').forEach(programmerFlash);
        $$('dialog[data-ouverte]').forEach(modale);      // fenêtre à rouvrir (formulaire en erreur, par exemple)
        $$('[data-filtre]').forEach((champ) => { if (champ.value) filtrer(champ); });
        $$('[data-carrousel]').forEach(initCarrousel);
        if (location.hash === '#lateral' || location.hash === '#site-menu') history.replaceState(null, '', location.pathname + location.search);
        majConnexion();

        // Service worker : coque de l'application en cache, page de repli hors connexion (sw.js à la racine du site).
        if ('serviceWorker' in navigator && (location.protocol === 'https:' || ['localhost', '127.0.0.1'].includes(location.hostname))) {
            navigator.serviceWorker.register(BASE + 'sw.js', { scope: BASE }).catch(() => { /* pas de service worker : le site marche sans */ });
        }
    }
    // Après les scripts différés des modules (lignes.js…), pour que les brouillons retrouvent leurs lignes.
    if (document.readyState === 'complete') demarrer(); else document.addEventListener('DOMContentLoaded', demarrer);
})();
