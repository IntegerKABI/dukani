// Dukani — compléments du module Approvisionnements (chargé seul pour les vues de views/appros/).
//   Saisie d'un achat   : total « articles + frais » de la barre d'actions ([data-appros-total]).
//   Réception           : « Tout accepter », reste après la réception, observation obligatoire en cas de refus.
//   Règlement           : le taux n'est demandé que si la caisse choisie n'est pas dans la devise de l'achat.
// Le serveur reste seul juge : ces aides ne font que prévenir une saisie qui serait refusée.
(() => {
    'use strict';
    const D = window.Dukani;
    if (!D) return;
    const $ = (selecteur, contexte = document) => contexte.querySelector(selecteur);
    const $$ = (selecteur, contexte = document) => Array.from(contexte.querySelectorAll(selecteur));
    const pieces = (n) => n + (n > 1 ? ' pièces' : ' pièce');

    // ------------------------------------------------------------------ Saisie d'un achat : articles + frais
    const totaux = {};
    document.addEventListener('dukani:lignes', (ev) => {
        const cible = $('[data-appros-total]');
        if (!cible || !(ev.target instanceof Element) || !ev.target.id) return;
        totaux[ev.target.id] = ev.detail.total;
        const somme = Math.round(((totaux.lignes || 0) + (totaux.frais || 0)) * 100) / 100;
        cible.textContent = D.argent(somme, ev.detail.devise);
    });
    // lignes.js a déjà fait son premier calcul avant le chargement de ce script : on le lui redemande.
    if ($('[data-appros-total]') && D.lignes) $$('[data-lignes]').forEach((bloc) => D.lignes.calculer(bloc));

    // ------------------------------------------------------------------ Réception et contrôle
    const entier = (champ) => (champ && /^\d+$/.test(champ.value.trim()) ? parseInt(champ.value, 10) : 0);
    function controler(ligne) {
        const reste = Number(ligne.dataset.reste) || 0;
        const acceptee = entier($('[data-appros-acceptee]', ligne));
        const refusee = entier($('[data-appros-refusee]', ligne));
        const observation = $('[data-appros-observation]', ligne);
        const etat = $('[data-appros-etat]', ligne);
        const trop = acceptee + refusee > reste;
        if (observation) observation.required = refusee > 0;
        $$('[data-appros-acceptee], [data-appros-refusee]', ligne).forEach((champ) => {
            if (trop) champ.setAttribute('aria-invalid', 'true'); else champ.removeAttribute('aria-invalid');
        });
        if (etat) {
            etat.classList.toggle('texte-danger', trop);
            etat.classList.toggle('texte-succes', !trop && acceptee + refusee === reste && reste > 0);
            if (trop) etat.textContent = 'Vous saisissez ' + pieces(acceptee + refusee) + ' alors qu\'il en reste ' + reste + ' à recevoir.';
            else if (acceptee + refusee === 0) etat.textContent = '';
            else if (acceptee + refusee === reste) etat.textContent = 'Ligne complète après cette réception.';
            else etat.textContent = 'Restera à recevoir : ' + pieces(reste - acceptee - refusee) + '.';
        }
        return acceptee;
    }
    function recapituler(form) {
        const total = $$('[data-appros-ligne]', form).reduce((somme, ligne) => somme + controler(ligne), 0);
        const cible = $('[data-appros-acceptees]', form);
        if (cible) cible.textContent = pieces(total);
    }
    document.addEventListener('input', (ev) => {
        const form = ev.target instanceof Element ? ev.target.closest('[data-appros-reception]') : null;
        if (form) recapituler(form);
    });
    document.addEventListener('click', (ev) => {
        const bouton = ev.target instanceof Element ? ev.target.closest('[data-appros-tout]') : null;
        if (!bouton) return;
        const form = bouton.closest('[data-appros-reception]');
        // Chaque ligne reçoit son reste, moins ce qui vient d'y être refusé.
        $$('[data-appros-ligne]', form).forEach((ligne) => {
            const champ = $('[data-appros-acceptee]', ligne);
            if (champ) champ.value = Math.max(0, (Number(ligne.dataset.reste) || 0) - entier($('[data-appros-refusee]', ligne)));
        });
        recapituler(form);
    });
    $$('[data-appros-reception]').forEach(recapituler);

    // ------------------------------------------------------------------ Règlement : taux seulement entre deux devises
    function ajusterTaux(liste) {
        const choix = liste.selectedOptions[0];
        const bloc = $('[data-appros-taux]', liste.form);
        if (bloc) bloc.hidden = !choix || choix.dataset.devise === liste.dataset.devise;
    }
    document.addEventListener('change', (ev) => {
        if (ev.target instanceof Element && ev.target.matches('[data-appros-caisse]')) ajusterTaux(ev.target);
    });
    $$('[data-appros-caisse]').forEach(ajusterTaux);
})();
