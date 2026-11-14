// Dukani — script du guide de style (?page=guide). Exemple de script de module : assets/js/<module>.js est chargé
// d'office après app.js, et s'appuie sur window.Dukani (flash, modale, confirmer, argent…).
(() => {
    'use strict';
    const MESSAGES = {
        succes: 'Vente enregistrée. Le reçu est prêt à imprimer.',
        erreur: 'Stock insuffisant : il reste 2 pièces de « Robe wax — L / Bleu ».',
        alerte: 'La caisse d\'hier n\'a pas été clôturée.',
        info: 'Le taux du jour a été mis à jour : ' + window.Dukani.argent(2800, 'CDF') + ' pour 1 $.',
    };
    document.addEventListener('click', (ev) => {
        const bouton = ev.target instanceof Element ? ev.target.closest('[data-guide-flash]') : null;
        if (bouton) window.Dukani.flash(bouton.dataset.guideFlash, MESSAGES[bouton.dataset.guideFlash]);
    });
})();
