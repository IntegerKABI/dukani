// Dukani — lignes de saisie d'articles (ventes, achats, inventaires) : ajout et retrait de lignes, totaux, et
// sélecteur d'articles qui interroge ?page=articles-recherche (nom, référence ou code-barres ; une douchette convient).
// Chargé à la demande : vue('ventes/nouvelle', [..., 'scripts' => ['lignes']]). HTML attendu : docs/DESIGN.md, « Lignes de saisie ».
//
//   <div class="lignes-saisie" data-lignes data-devise="USD" data-prix="prix_vente">      (data-prix : prix_vente, prix_achat ou aucun)
//     <div data-lignes-corps> … lignes déjà enregistrées, rendues par PHP … </div>
//     <template data-lignes-modele> <div class="ligne-saisie" data-ligne> … name="lignes[__i__][quantite]" … </div> </template>
//     <button type="button" data-ajouter-ligne>…</button>   <strong data-total></strong>
//   </div>
//
// Options du bloc : data-devise-champ="#devise" (devise lue dans un champ), data-taux-champ="#taux", data-controle-stock
// (signale une quantité supérieure au disponible), data-ajout-auto (nouvelle ligne après chaque article choisi),
// data-sans-ligne-initiale. Événements émis : « dukani:lignes » sur le bloc (detail : total, nombre, devise) à chaque
// changement ; « dukani:article » sur la ligne (detail : l'article choisi) quand un article est choisi.
(() => {
    'use strict';
    const D = window.Dukani;
    if (!D) return;
    const $ = (selecteur, contexte = document) => contexte.querySelector(selecteur);
    const $$ = (selecteur, contexte = document) => Array.from(contexte.querySelectorAll(selecteur));

    const lignesDe = (bloc) => $$('[data-ligne]', bloc);
    function deviseDe(bloc) {
        const champ = bloc.dataset.deviseChamp && $(bloc.dataset.deviseChamp);
        return (champ && champ.value) || bloc.dataset.devise || 'USD';
    }

    /** Les noms de champs suivent l'ordre des lignes : lignes[0][…], lignes[1][…]… sans trou après un retrait. */
    function renumeroter(bloc) {
        lignesDe(bloc).forEach((ligne, i) => {
            $$('[name]', ligne).forEach((champ) => {
                if (champ.dataset.nom === undefined) champ.dataset.nom = champ.getAttribute('name').replace(/\[\d+\]/, '[__i__]');
                champ.setAttribute('name', champ.dataset.nom.replace('__i__', i));
            });
        });
    }

    function calculer(bloc) {
        const devise = deviseDe(bloc);
        const lignes = lignesDe(bloc);
        let total = 0;
        lignes.forEach((ligne) => {
            const champQte = $('[data-qte]', ligne);
            const champPrix = $('[data-prix]', ligne);
            const quantite = champQte ? D.nombre(champQte.value) : 0;
            const montant = Math.round(quantite * (champPrix ? D.nombre(champPrix.value) : 0) * 100) / 100;
            total += montant;
            const sortie = $('[data-total-ligne]', ligne);
            if (sortie) sortie.textContent = D.argent(montant, devise);
            // Quantité demandée supérieure au stock disponible : signalée, jamais bloquée ici (le serveur tranche).
            if (bloc.hasAttribute('data-controle-stock') && champQte && ligne.dataset.disponible !== undefined) {
                const disponible = Number(ligne.dataset.disponible);
                const manque = quantite > disponible;
                const info = $('[data-article-info]', ligne);
                if (manque) champQte.setAttribute('aria-invalid', 'true'); else champQte.removeAttribute('aria-invalid');
                if (info) {
                    info.classList.toggle('texte-danger', manque);
                    info.textContent = (manque ? 'Stock insuffisant : ' : (ligne.dataset.reference ? 'Réf. ' + ligne.dataset.reference + ' · ' : ''))
                        + disponible + (disponible > 1 ? ' disponibles' : ' disponible');
                }
            }
        });
        total = Math.round(total * 100) / 100;
        const cibles = $$('[data-total]', bloc).concat(bloc.id ? $$('[data-total-de="#' + bloc.id + '"]') : []);
        cibles.forEach((el) => { el.textContent = D.argent(total, devise); });
        const vide = $('[data-lignes-vide]', bloc);
        if (vide) vide.hidden = lignes.length > 0;
        bloc.dispatchEvent(new CustomEvent('dukani:lignes', { bubbles: true, detail: { total, nombre: lignes.length, devise } }));
        return total;
    }

    /** Dukani.lignes.ajouter(bloc) : ajoute une ligne vide (copie du <template data-lignes-modele>) et la renvoie. */
    function ajouter(bloc, focus = false) {
        const modele = $('template[data-lignes-modele]', bloc);
        if (!modele) return null;
        const ligne = modele.content.firstElementChild.cloneNode(true);
        ($('[data-lignes-corps]', bloc) || bloc).appendChild(ligne);
        renumeroter(bloc);
        calculer(bloc);
        if (focus) {
            const premier = $('[data-article-saisie], input:not([type="hidden"]), select', ligne);
            if (premier) premier.focus();
        }
        return ligne;
    }
    function retirer(ligne) {
        const bloc = ligne.closest('[data-lignes]');
        ligne.remove();
        renumeroter(bloc);
        calculer(bloc);
    }

    // ------------------------------------------------------------------ Sélecteur d'articles
    let ouvert = null;          // { zone, liste, resultats, actif }
    let minuterie = 0;
    let requete = null;
    let numero = 0;

    function fermer() {
        if (!ouvert) return;
        ouvert.liste.remove();
        const saisie = $('[data-article-saisie]', ouvert.zone);
        if (saisie) { saisie.setAttribute('aria-expanded', 'false'); saisie.removeAttribute('aria-activedescendant'); }
        ouvert = null;
    }
    function ouvrir(zone) {
        if (ouvert && ouvert.zone === zone) return ouvert;
        fermer();
        const liste = document.createElement('ul');
        liste.className = 'suggestions';
        liste.id = 'suggestions-' + (++numero);
        liste.setAttribute('role', 'listbox');
        zone.appendChild(liste);
        const saisie = $('[data-article-saisie]', zone);
        saisie.setAttribute('role', 'combobox');
        saisie.setAttribute('aria-autocomplete', 'list');
        saisie.setAttribute('aria-controls', liste.id);
        saisie.setAttribute('aria-expanded', 'true');
        ouvert = { zone, liste, resultats: [], actif: -1 };
        return ouvert;
    }
    function message(zone, texte) {
        const etat = ouvrir(zone);
        etat.resultats = [];
        etat.actif = -1;
        etat.liste.textContent = '';
        const li = document.createElement('li');
        li.className = 'suggestions-message';
        li.textContent = texte;
        etat.liste.appendChild(li);
    }
    function activer(indice) {
        if (!ouvert || !ouvert.resultats.length) return;
        const options = $$('[role="option"]', ouvert.liste);
        ouvert.actif = (indice + options.length) % options.length;
        options.forEach((option, i) => option.setAttribute('aria-selected', String(i === ouvert.actif)));
        options[ouvert.actif].scrollIntoView({ block: 'nearest' });
        $('[data-article-saisie]', ouvert.zone).setAttribute('aria-activedescendant', options[ouvert.actif].id);
    }
    /** Prix du catalogue (devise principale de la boutique) converti dans la devise du document. */
    function prixPour(bloc, article, reponse) {
        const cle = bloc.dataset.prix || 'prix_vente';
        if (cle === 'aucun' || article[cle] == null) return null;
        const devise = deviseDe(bloc);
        const champTaux = bloc.dataset.tauxChamp && $(bloc.dataset.tauxChamp);
        const taux = (champTaux && D.nombre(champTaux.value)) || Number(reponse.taux) || 0;
        let prix = Number(article[cle]);
        if (reponse.devise && reponse.devise !== devise && taux > 0) prix = reponse.devise === 'USD' ? prix * taux : prix / taux;
        return devise === 'CDF' ? Math.round(prix) : Math.round(prix * 100) / 100;
    }
    function choisir(zone, article, reponse) {
        const ligne = zone.closest('[data-ligne]');
        const bloc = zone.closest('[data-lignes]');
        const saisie = $('[data-article-saisie]', zone);
        fermer();
        // Article déjà présent sur une autre ligne : on augmente sa quantité plutôt que de le répéter.
        const jumelle = bloc && lignesDe(bloc).find((l) => l !== ligne && ($('[data-article-id]', l) || {}).value === String(article.id));
        if (jumelle && $('[data-qte]', jumelle) && !bloc.hasAttribute('data-sans-fusion')) {
            const quantite = $('[data-qte]', jumelle);
            quantite.value = D.nombre(quantite.value) + 1;
            saisie.value = '';
            calculer(bloc);
            saisie.focus();
            return;
        }
        $('[data-article-id]', zone).value = article.id;
        saisie.value = article.libelle;
        if (ligne) {
            ligne.dataset.disponible = article.disponible;
            ligne.dataset.reference = article.reference || '';
            const info = $('[data-article-info]', ligne);
            if (info) {
                info.classList.remove('texte-danger');
                info.textContent = (article.reference ? 'Réf. ' + article.reference + ' · ' : '') + article.disponible + (article.disponible > 1 ? ' disponibles' : ' disponible');
            }
            const champPrix = $('[data-prix]', ligne);
            const prix = bloc ? prixPour(bloc, article, reponse) : null;
            if (champPrix && prix !== null) champPrix.value = Number.isInteger(prix) ? String(prix) : prix.toFixed(2).replace('.', ',');
            ligne.dispatchEvent(new CustomEvent('dukani:article', { bubbles: true, detail: article }));
        }
        if (bloc) calculer(bloc);
        if (bloc && bloc.hasAttribute('data-ajout-auto') && ligne === lignesDe(bloc).pop()) {
            ajouter(bloc, true);
        } else {
            const quantite = ligne && $('[data-qte]', ligne);
            if (quantite) { quantite.focus(); quantite.select(); }
        }
    }
    function afficher(zone, reponse, choixDirect) {
        const resultats = Array.isArray(reponse.resultats) ? reponse.resultats : [];
        const saisie = $('[data-article-saisie]', zone);
        const texte = saisie.value.trim().toLowerCase();
        if (!resultats.length) { message(zone, 'Aucun article ne correspond.'); return; }
        // Douchette ou Entrée : un seul résultat, ou un code-barres / une référence exacte, est pris d'office.
        const exact = resultats.find((r) => String(r.code_barres).toLowerCase() === texte || String(r.reference).toLowerCase() === texte);
        if (choixDirect && (resultats.length === 1 || exact)) { choisir(zone, exact || resultats[0], reponse); return; }
        const etat = ouvrir(zone);
        const bloc = zone.closest('[data-lignes]');
        etat.resultats = resultats;
        etat.reponse = reponse;
        etat.actif = -1;
        etat.liste.textContent = '';
        resultats.forEach((article, i) => {
            const li = document.createElement('li');
            li.id = etat.liste.id + '-' + i;
            li.setAttribute('role', 'option');
            li.setAttribute('aria-selected', 'false');
            li.dataset.indice = i;
            const bloc_texte = document.createElement('div');
            bloc_texte.className = 'suggestion-texte';
            const nom = document.createElement('strong');
            nom.textContent = article.libelle;
            const detail = document.createElement('span');
            detail.textContent = (article.reference ? 'Réf. ' + article.reference + ' · ' : '') + article.disponible + (article.disponible > 1 ? ' disponibles' : ' disponible');
            if (article.disponible <= 0) detail.className = 'texte-danger';
            bloc_texte.append(nom, detail);
            li.appendChild(bloc_texte);
            const prix = bloc ? prixPour(bloc, article, reponse) : null;
            if (prix !== null) {
                const montant = document.createElement('span');
                montant.className = 'suggestion-prix';
                montant.textContent = D.argent(prix, deviseDe(bloc));
                li.appendChild(montant);
            }
            etat.liste.appendChild(li);
        });
    }
    function chercher(zone, choixDirect = false) {
        const saisie = $('[data-article-saisie]', zone);
        const texte = saisie.value.trim();
        clearTimeout(minuterie);
        if (requete) requete.abort();
        if (!texte) { fermer(); return; }
        if (!D.enLigne()) { message(zone, 'Hors connexion : la recherche d\'articles attend le retour d\'Internet.'); return; }
        requete = new AbortController();
        fetch(D.url('articles-recherche', { q: texte }), { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: requete.signal })
            .then((r) => (r.ok && (r.headers.get('Content-Type') || '').includes('json') ? r.json() : Promise.reject(new Error('reponse'))))
            .then((reponse) => { if (saisie.value.trim() === texte) afficher(zone, reponse, choixDirect); })
            .catch((erreur) => { if (erreur.name !== 'AbortError') message(zone, 'Recherche indisponible. Vérifiez la connexion, puis réessayez.'); });
    }

    // ------------------------------------------------------------------ Écouteurs délégués
    document.addEventListener('click', (ev) => {
        const cible = ev.target instanceof Element ? ev.target : null;
        if (!cible) return;
        const option = cible.closest('.suggestions [role="option"]');
        if (option && ouvert) { choisir(ouvert.zone, ouvert.resultats[Number(option.dataset.indice)], ouvert.reponse); return; }
        if (ouvert && !cible.closest('[data-article]')) fermer();
        const plus = cible.closest('[data-ajouter-ligne]');
        if (plus) { ajouter(plus.closest('[data-lignes]'), true); return; }
        const moins = cible.closest('[data-retirer-ligne]');
        if (moins) retirer(moins.closest('[data-ligne]'));
    });
    document.addEventListener('input', (ev) => {
        const cible = ev.target instanceof Element ? ev.target : null;
        if (!cible) return;
        if (cible.matches('[data-article-saisie]')) {
            const zone = cible.closest('[data-article]');
            $('[data-article-id]', zone).value = '';   // le texte a changé : l'ancien choix ne vaut plus
            clearTimeout(minuterie);
            minuterie = setTimeout(() => chercher(zone), 220);
            return;
        }
        const bloc = cible.closest('[data-lignes]');
        if (bloc && cible.matches('[data-qte], [data-prix]')) calculer(bloc);
    });
    document.addEventListener('change', (ev) => {
        // Devise ou taux du document modifié : les totaux sont recalculés.
        $$('[data-lignes]').forEach((bloc) => {
            if ([bloc.dataset.deviseChamp, bloc.dataset.tauxChamp].some((s) => s && ev.target instanceof Element && ev.target.matches(s))) calculer(bloc);
        });
    });
    document.addEventListener('keydown', (ev) => {
        const cible = ev.target instanceof Element ? ev.target : null;
        if (!cible || !cible.matches('[data-article-saisie]')) return;
        const zone = cible.closest('[data-article]');
        if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
            if (ouvert && ouvert.resultats.length) { ev.preventDefault(); activer(ouvert.actif + (ev.key === 'ArrowDown' ? 1 : -1)); }
        } else if (ev.key === 'Enter') {
            ev.preventDefault();   // Entrée (ou la douchette) ne doit jamais envoyer le formulaire depuis ce champ
            if (ouvert && ouvert.zone === zone && ouvert.actif >= 0) choisir(zone, ouvert.resultats[ouvert.actif], ouvert.reponse);
            else chercher(zone, true);
        } else if (ev.key === 'Escape' && ouvert) {
            ev.stopPropagation();
            fermer();
        }
    });
    // Brouillon restauré (app.js) : les totaux suivent les valeurs remises.
    document.addEventListener('dukani:brouillon-restaure', (ev) => $$('[data-lignes]', ev.target).forEach(calculer));

    D.lignes = { ajouter, retirer, calculer };

    // Mise en route : une première ligne vide, puis les totaux des lignes déjà présentes.
    $$('[data-lignes]').forEach((bloc) => {
        if (!lignesDe(bloc).length && !bloc.hasAttribute('data-sans-ligne-initiale')) ajouter(bloc); else { renumeroter(bloc); calculer(bloc); }
    });
})();
