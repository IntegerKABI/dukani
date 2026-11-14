// Dukani — script du module Livraisons (chargé d'office pour les vues de views/livraisons/).
//   1. Preuve de remise : n'affiche que le champ de la preuve choisie (code, signature, photo, autre).
//   2. « Utiliser ma position » : joint le point GPS du téléphone à une remise ou à un échec — jamais obligatoire.
//   3. Reversement : ne propose que les caisses de la devise choisie.
// Sans ce script tout reste utilisable : les champs sont tous visibles et le serveur ne lit que ceux qu'il lui faut.
(() => {
    'use strict';

    // ------------------------------------------------------------------ 1. Preuve de remise
    const montrerPreuve = (form) => {
        const choix = form.querySelector('input[name="preuve_type"]:checked');
        form.querySelectorAll('[data-preuve]').forEach((bloc) => {
            bloc.hidden = !choix || bloc.dataset.preuve !== choix.value;
        });
    };
    document.querySelectorAll('[data-livraisons-preuves]').forEach(montrerPreuve);
    document.addEventListener('change', (ev) => {
        const champ = ev.target;
        if (!(champ instanceof HTMLInputElement) || champ.name !== 'preuve_type') return;
        const form = champ.closest('[data-livraisons-preuves]');
        if (!form) return;
        montrerPreuve(form);
        const premier = form.querySelector('[data-preuve="' + champ.value + '"] input:not([type="file"]), [data-preuve="' + champ.value + '"] textarea');
        if (premier) premier.focus();
    });

    // ------------------------------------------------------------------ 2. Position du téléphone
    if ('geolocation' in navigator) {
        document.querySelectorAll('[data-position]').forEach((bouton) => { bouton.hidden = false; });
    }
    const ERREURS_POSITION = {
        1: 'Position refusée : autorisez la localisation pour ce site, ou continuez sans.',
        2: 'Position introuvable pour l\'instant. Vous pouvez continuer sans.',
        3: 'La position met trop de temps à arriver. Vous pouvez continuer sans.',
    };
    document.addEventListener('click', (ev) => {
        const bouton = ev.target instanceof Element ? ev.target.closest('[data-position]') : null;
        if (!bouton) return;
        const bloc = bouton.closest('[data-position-bloc]');
        if (!bloc) return;
        const etat = bloc.querySelector('[data-position-etat]');
        const lat = bloc.querySelector('[data-position-lat]');
        const lng = bloc.querySelector('[data-position-lng]');
        const dire = (texte) => { if (etat) etat.textContent = texte; };
        bouton.disabled = true;
        dire('Recherche de la position…');
        navigator.geolocation.getCurrentPosition((position) => {
            lat.value = position.coords.latitude.toFixed(7);
            lng.value = position.coords.longitude.toFixed(7);
            bouton.disabled = false;
            dire('Position jointe (à ' + Math.round(position.coords.accuracy) + ' m près).');
        }, (erreur) => {
            lat.value = '';
            lng.value = '';
            bouton.disabled = false;
            dire(ERREURS_POSITION[erreur.code] || ERREURS_POSITION[2]);
        }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
    });

    // ------------------------------------------------------------------ 3. Reversement : caisses de la devise choisie
    const filtrerCaisses = (form) => {
        const devise = form.querySelector('[data-reversement-devise]');
        const caisse = form.querySelector('[data-reversement-caisse]');
        if (!devise || !caisse) return;
        let compatibles = [];
        Array.from(caisse.options).forEach((option) => {
            if (!option.value) return;
            const bonne = option.dataset.devise === devise.value;
            option.hidden = !bonne;
            option.disabled = !bonne;
            if (bonne) compatibles.push(option);
        });
        const choisie = caisse.selectedOptions[0];
        if (choisie && choisie.disabled) caisse.value = '';
        // Une seule caisse possible : inutile de la faire choisir.
        if (!caisse.value && compatibles.length === 1) caisse.value = compatibles[0].value;
    };
    document.querySelectorAll('[data-livraisons-reversement]').forEach(filtrerCaisses);
    document.addEventListener('change', (ev) => {
        const champ = ev.target instanceof Element ? ev.target.closest('[data-reversement-devise]') : null;
        if (champ && champ.form) filtrerCaisses(champ.form);
    });
})();
