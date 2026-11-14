// Dukani — compléments du module Stock (chargé seul pour les vues de views/stock/).
//   Saisie d'un inventaire (<form data-stock-comptage>) : écart affiché pendant la saisie, nombre de lignes modifiées,
//   et confirmation avant de quitter la page avec une saisie non enregistrée.
// L'écart montré ici est indicatif : le serveur relève le stock théorique au moment de l'enregistrement.
(() => {
    'use strict';
    const $ = (selecteur, contexte = document) => contexte.querySelector(selecteur);
    const $$ = (selecteur, contexte = document) => Array.from(contexte.querySelectorAll(selecteur));
    const signe = (n) => (n > 0 ? '+' + n : n < 0 ? '−' + Math.abs(n) : '0');

    function apercu(ligne) {
        const champ = $('[data-stock-compte]', ligne);
        const cellule = $('[data-stock-ecart]', ligne);
        if (!champ || !cellule || champ.value === champ.defaultValue) return false;   // ligne inchangée : l'écart enregistré reste affiché
        const saisie = champ.value.trim();
        cellule.classList.remove('texte-danger', 'texte-alerte');
        if (!/^\d+$/.test(saisie)) {
            cellule.textContent = '—';
            return true;
        }
        // Une quantité nouvelle ou modifiée sera comparée au stock présent au moment de l'enregistrement.
        const ecart = parseInt(saisie, 10) - Number(ligne.dataset.actuel || 0);
        cellule.textContent = signe(ecart);
        if (ecart !== 0) cellule.classList.add(ecart < 0 ? 'texte-danger' : 'texte-alerte');
        return true;
    }
    function resumer(form) {
        const modifiees = $$('[data-stock-ligne]', form).filter(apercu).length;
        const cible = $('[data-stock-resume]', form);
        if (cible) cible.textContent = modifiees ? modifiees + (modifiees > 1 ? ' lignes à enregistrer' : ' ligne à enregistrer') : 'Aucun changement';
        form.dataset.stockModifie = modifiees ? '1' : '';
    }
    document.addEventListener('input', (ev) => {
        const form = ev.target instanceof Element ? ev.target.closest('[data-stock-comptage]') : null;
        if (form) resumer(form);
    });

    // Changer de page, de filtre ou de rubrique avec des quantités non enregistrées les perdrait : le navigateur demande confirmation.
    let envoi = false;
    document.addEventListener('submit', (ev) => {
        if (ev.target instanceof Element && ev.target.matches('[data-stock-comptage]')) envoi = true;
    });
    window.addEventListener('beforeunload', (ev) => {
        if (envoi || !$$('[data-stock-comptage]').some((form) => form.dataset.stockModifie === '1')) return;
        ev.preventDefault();
        ev.returnValue = '';
    });
})();
