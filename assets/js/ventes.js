// Dukani — module Ventes (chargé d'office pour les vues views/ventes/…, après app.js et lignes.js).
//   1. Formulaire de vente (data-ventes-formulaire) : mode de remise, devise, remise, frais et total, recherche d'un
//      client enregistré (?page=clients-recherche), caisse proposée pour la vente comptoir.
//   2. Fenêtres « Encaisser » et « Rembourser » de la fiche (data-ventes-argent) : montant proposé dans la devise
//      choisie, caisses de cette devise.
// Rien ici ne décide : le serveur recalcule les prix, la remise autorisée, le total et le reste à payer.
(() => {
    'use strict';
    const D = window.Dukani;
    if (!D) return;
    const $ = (selecteur, contexte = document) => contexte.querySelector(selecteur);
    const $$ = (selecteur, contexte = document) => Array.from(contexte.querySelectorAll(selecteur));
    const TYPE_PAR_MOYEN = { especes: 'caisse', mobile_money: 'mobile_money', virement: 'banque' };

    /** Montant d'un champ de saisie : « 18,5 » ; les francs n'ont pas de centimes. */
    const pourChamp = (montant, devise) => (devise === 'CDF' || Number.isInteger(montant) ? String(Math.round(montant)) : montant.toFixed(2).replace('.', ','));
    /** Conversion entre dollars et francs au taux donné (francs pour 1 dollar). */
    function convertir(montant, de, vers, taux) {
        if (de === vers || !(taux > 0)) return montant;
        return de === 'USD' ? montant * taux : montant / taux;
    }
    /** Arrondi au-dessus, à la plus petite unité de la devise : la somme proposée couvre toujours ce qui est dû. */
    const arrondiHaut = (montant, devise) => (devise === 'CDF' ? Math.ceil(montant - 1e-6) : Math.ceil(montant * 100 - 1e-6) / 100);

    /** Ne laisse choisir que les caisses de la devise, et propose celle qui correspond au moyen de paiement. */
    function filtrerCaisses(liste, devise, moyen) {
        if (!liste) return;
        const options = Array.from(liste.options);
        options.forEach((o) => { const autre = o.dataset.devise && o.dataset.devise !== devise; o.hidden = autre; o.disabled = autre; });
        const possibles = options.filter((o) => !o.disabled && o.value !== '');
        const courante = liste.selectedOptions[0];
        const voulu = TYPE_PAR_MOYEN[moyen];
        const garde = courante && !courante.disabled && courante.value !== '' && (!voulu || courante.dataset.type === voulu || !possibles.some((o) => o.dataset.type === voulu));
        if (!garde) {
            const choix = possibles.find((o) => o.dataset.type === voulu) || possibles[0];
            liste.value = choix ? choix.value : '';
        }
    }
    const moyenDe = (form) => ($('[data-ventes-moyen]:checked', form) || {}).value || 'especes';

    // ------------------------------------------------------------------ 1. Formulaire de vente
    function initFormulaire(form) {
        const bloc = $('[data-lignes]', form);
        const champDevise = $('[data-ventes-devise]', form);
        const champTaux = $('[data-ventes-taux]', form);
        const champRemise = $('[data-ventes-remise]', form);
        const champFrais = $('[data-ventes-frais]', form);
        const aideRemise = $('[data-ventes-remise-aide]', form);
        const texteAide = aideRemise ? aideRemise.textContent : '';
        const plafond = form.dataset.plafondRemise !== undefined ? Number(form.dataset.plafondRemise) : null;
        let sousTotal = 0;

        const devise = () => (champDevise && champDevise.value) || 'USD';
        const livraison = () => (($('[data-ventes-mode]:checked', form) || {}).value === 'livraison');

        function totaux() {
            const d = devise();
            const remise = champRemise ? D.nombre(champRemise.value) : 0;
            const frais = livraison() && champFrais ? D.nombre(champFrais.value) : 0;
            const total = Math.round((sousTotal - remise + frais) * 100) / 100;
            const ecrire = (selecteur, texte) => $$(selecteur, form).forEach((el) => { el.textContent = texte; });
            ecrire('[data-ventes-sous-total]', D.argent(sousTotal, d));
            ecrire('[data-ventes-total-remise]', '− ' + D.argent(remise, d));
            ecrire('[data-ventes-total-frais]', D.argent(frais, d));
            ecrire('[data-ventes-total]', D.argent(Math.max(0, total), d));
            $$('[data-ventes-ligne-remise]', form).forEach((el) => { el.hidden = !(remise > 0); });
            $$('[data-ventes-ligne-frais]', form).forEach((el) => { el.hidden = !(frais > 0); });
            // Remise au-delà du plafond du vendeur (ou du sous-total) : signalée tout de suite, refusée par le serveur.
            if (champRemise && aideRemise) {
                const maximum = plafond !== null ? Math.round(sousTotal * plafond) / 100 : sousTotal;
                const trop = remise > maximum + 0.004;
                aideRemise.classList.toggle('texte-danger', trop);
                aideRemise.textContent = trop
                    ? (plafond !== null ? 'Remise trop élevée : au plus ' + D.argent(maximum, d) + ' sur cette vente. Au-delà, demandez à un gérant.' : 'La remise dépasse le sous-total.')
                    : texteAide;
                if (trop) champRemise.setAttribute('aria-invalid', 'true'); else champRemise.removeAttribute('aria-invalid');
            }
        }

        function mode() {
            const l = livraison();
            $$('[data-ventes-livraison]', form).forEach((el) => { el.hidden = !l; });
            $$('[data-ventes-requis]', form).forEach((el) => { el.hidden = !l; });
            $$('[data-ventes-comptoir], [data-ventes-bouton-comptoir]', form).forEach((el) => { el.hidden = l; });
            totaux();
        }

        function deviseChangee(convertirPrix) {
            const d = devise();
            $$('[data-ventes-devise-libelle]', form).forEach((el) => { el.textContent = d; });
            filtrerCaisses($('[data-ventes-caisse]', form), d, moyenDe(form));
            // Les prix du catalogue (devise principale) sont reconvertis dans la nouvelle devise, au taux affiché.
            if (convertirPrix && bloc) {
                const taux = champTaux ? D.nombre(champTaux.value) : 0;
                $$('[data-ligne]', bloc).forEach((ligne) => {
                    const champ = $('[data-prix]', ligne);
                    if (!champ || ligne.dataset.prixCatalogue === undefined) return;
                    const prix = convertir(Number(ligne.dataset.prixCatalogue), form.dataset.devisePrincipale || 'USD', d, taux);
                    champ.value = pourChamp(d === 'CDF' ? Math.round(prix) : Math.round(prix * 100) / 100, d);
                });
                if (D.lignes) D.lignes.calculer(bloc);
            }
            totaux();
        }

        form.addEventListener('dukani:lignes', (ev) => { sousTotal = ev.detail.total; totaux(); });
        // Le prix du catalogue de l'article choisi est gardé sur sa ligne, pour un changement de devise ultérieur.
        form.addEventListener('dukani:article', (ev) => {
            const ligne = ev.target.closest('[data-ligne]');
            if (ligne && ev.detail && ev.detail.prix_vente != null) ligne.dataset.prixCatalogue = ev.detail.prix_vente;
        });
        form.addEventListener('input', (ev) => { if (ev.target === champRemise || ev.target === champFrais) totaux(); });
        form.addEventListener('change', (ev) => {
            const cible = ev.target;
            if (cible.matches('[data-ventes-mode]')) mode();
            else if (cible === champDevise || cible === champTaux) deviseChangee(true);
            else if (cible.matches('[data-ventes-moyen]')) filtrerCaisses($('[data-ventes-caisse]', form), devise(), moyenDe(form));
        });
        form.addEventListener('dukani:brouillon-restaure', () => { mode(); deviseChangee(false); etatClient(form); });

        initClient(form);
        if (bloc && D.lignes) sousTotal = D.lignes.calculer(bloc);
        mode();
        deviseChangee(false);
    }

    // ------------------------------------------------------------------ Recherche d'un client enregistré
    function etatClient(form) {
        const etat = $('[data-ventes-client-etat]', form);
        if (!etat) return;
        const id = ($('[data-ventes-client-id]', form) || {}).value;
        const nom = (($('[data-ventes-client-nom]', form) || {}).value || '').trim();
        etat.textContent = id ? 'Client enregistré' : (nom ? 'Nouveau client : il sera ajouté aux clients' : '');
    }

    function initClient(form) {
        const zone = $('[data-ventes-client]', form);
        const saisie = zone && $('[data-ventes-client-saisie]', zone);
        const champId = $('[data-ventes-client-id]', form);
        const champNom = $('[data-ventes-client-nom]', form);
        const champTelephone = $('[data-ventes-client-telephone]', form);
        if (!zone || !saisie || !champId || !champNom) return;
        let liste = null;
        let resultats = [];
        let actif = -1;
        let minuterie = 0;
        let requete = null;

        function fermer() {
            if (liste) liste.remove();
            liste = null;
            resultats = [];
            actif = -1;
            saisie.setAttribute('aria-expanded', 'false');
        }
        function ouvrir() {
            if (!liste) {
                liste = document.createElement('ul');
                liste.className = 'suggestions';
                liste.setAttribute('role', 'listbox');
                zone.appendChild(liste);
                saisie.setAttribute('aria-expanded', 'true');
            }
            liste.textContent = '';
            return liste;
        }
        function message(texte) {
            const li = document.createElement('li');
            li.className = 'suggestions-message';
            li.textContent = texte;
            ouvrir().appendChild(li);
            resultats = [];
            actif = -1;
        }
        function choisir(client) {
            fermer();
            champId.value = client.id;
            champNom.value = client.nom || '';
            if (champTelephone) champTelephone.value = client.telephone_affiche || client.telephone || '';
            // Coordonnées de livraison : reprises du client, sans écraser ce qui est déjà saisi.
            ['adresse', 'commune', 'quartier', 'repere'].forEach((nom) => {
                const champ = form.elements[nom];
                if (champ && !champ.value.trim() && client[nom]) champ.value = client[nom];
            });
            saisie.value = '';
            etatClient(form);
            champNom.dispatchEvent(new Event('change', { bubbles: true }));   // le brouillon suit
        }
        function afficher(clients) {
            if (!clients.length) { message('Aucun client enregistré ne correspond : saisissez son nom et son numéro ci-dessous.'); return; }
            const ul = ouvrir();
            resultats = clients;
            actif = -1;
            clients.forEach((client, i) => {
                const li = document.createElement('li');
                li.setAttribute('role', 'option');
                li.setAttribute('aria-selected', 'false');
                li.dataset.indice = i;
                const texte = document.createElement('div');
                texte.className = 'suggestion-texte';
                const nom = document.createElement('strong');
                nom.textContent = client.nom;
                const detail = document.createElement('span');
                detail.textContent = [client.telephone_affiche || client.telephone, client.commune, client.quartier].filter(Boolean).join(' · ');
                texte.append(nom, detail);
                li.appendChild(texte);
                ul.appendChild(li);
            });
        }
        function activer(indice) {
            if (!liste || !resultats.length) return;
            const options = $$('[role="option"]', liste);
            actif = (indice + options.length) % options.length;
            options.forEach((o, i) => o.setAttribute('aria-selected', String(i === actif)));
            options[actif].scrollIntoView({ block: 'nearest' });
        }
        function chercher() {
            const texte = saisie.value.trim();
            if (requete) requete.abort();
            if (texte.length < 2) { fermer(); return; }
            if (!D.enLigne()) { message('Hors connexion : saisissez le nom et le numéro du client ci-dessous.'); return; }
            requete = new AbortController();
            fetch(D.url('clients-recherche', { q: texte }), { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: requete.signal })
                .then((r) => (r.ok && (r.headers.get('Content-Type') || '').includes('json') ? r.json() : Promise.reject(new Error('reponse'))))
                .then((reponse) => { if (saisie.value.trim() === texte) afficher(Array.isArray(reponse.resultats) ? reponse.resultats : []); })
                .catch((erreur) => { if (erreur.name !== 'AbortError') message('Recherche indisponible : saisissez le nom et le numéro du client ci-dessous.'); });
        }

        saisie.setAttribute('role', 'combobox');
        saisie.setAttribute('aria-autocomplete', 'list');
        saisie.setAttribute('aria-expanded', 'false');
        saisie.addEventListener('input', () => { clearTimeout(minuterie); minuterie = setTimeout(chercher, 220); });
        saisie.addEventListener('keydown', (ev) => {
            if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
                if (resultats.length) { ev.preventDefault(); activer(actif + (ev.key === 'ArrowDown' ? 1 : -1)); }
            } else if (ev.key === 'Enter') {
                ev.preventDefault();   // Entrée dans la recherche ne doit pas envoyer la vente
                if (resultats.length) choisir(resultats[actif >= 0 ? actif : 0]);
            } else if (ev.key === 'Escape' && liste) {
                ev.stopPropagation();
                fermer();
            }
        });
        zone.addEventListener('click', (ev) => {
            const option = ev.target instanceof Element ? ev.target.closest('[role="option"]') : null;
            if (option && resultats.length) choisir(resultats[Number(option.dataset.indice)]);
        });
        document.addEventListener('click', (ev) => { if (liste && ev.target instanceof Element && !ev.target.closest('[data-ventes-client]')) fermer(); });
        // Le nom est retapé : ce n'est plus le client choisi, mais un nouveau client.
        champNom.addEventListener('input', () => { champId.value = ''; etatClient(form); });
        etatClient(form);
    }

    // ------------------------------------------------------------------ 2. Encaisser et rembourser (fiche d'une vente)
    function initArgent(form) {
        const champMontant = $('[data-ventes-argent-montant]', form);
        const champDevise = $('[data-ventes-argent-devise]', form);
        const liste = $('[data-ventes-caisse]', form);
        const aide = $('[data-ventes-argent-aide]', form);
        if (!champMontant || !champDevise) return;
        const du = Number(form.dataset.montant) || 0;             // dans la devise de la vente
        const deviseVente = form.dataset.deviseVente || 'USD';
        const taux = Number(form.dataset.taux) || 0;
        const libelle = form.dataset.libelle || 'Reste à payer';
        let propose = champMontant.value;                           // dernier montant proposé : remplacé tant qu'il n'a pas été retouché

        function maj(proposer) {
            const devise = champDevise.value;
            const montant = arrondiHaut(convertir(du, deviseVente, devise, taux), devise);
            if (proposer && (champMontant.value === propose || champMontant.value.trim() === '')) {
                champMontant.value = pourChamp(montant, devise);
                propose = champMontant.value;
            }
            if (aide) {
                aide.textContent = libelle + ' : ' + D.argent(du, deviseVente)
                    + (devise !== deviseVente ? ', soit ' + D.argent(montant, devise) + ' au taux de ' + D.argent(taux, 'CDF') + ' pour 1 $' : '') + '.';
            }
            filtrerCaisses(liste, devise, moyenDe(form));
        }
        champDevise.addEventListener('change', () => maj(true));
        form.addEventListener('change', (ev) => { if (ev.target.matches('[data-ventes-moyen]')) filtrerCaisses(liste, champDevise.value, moyenDe(form)); });
        maj(false);
    }

    $$('form[data-ventes-formulaire]').forEach(initFormulaire);
    $$('form[data-ventes-argent]').forEach(initArgent);
})();
