// Dukani — complément du module Paramètres (vues views/parametres/…).
// Bouton « Proposer » d'un mot de passe provisoire : <button type="button" data-parametres-generer="#champ">.
// Le mot de passe est tiré au hasard dans le navigateur, affiché en clair pour être recopié, et rien n'est envoyé
// tant que le formulaire n'est pas validé.
(() => {
    'use strict';

    // Sans caractères ambigus (0/O, 1/l/I) : il sera dicté ou recopié à la main.
    const ALPHABET = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    function motDePasse(longueur) {
        const tirage = new Uint32Array(longueur);
        window.crypto.getRandomValues(tirage);
        let texte = '';
        for (let i = 0; i < longueur; i++) {
            texte += ALPHABET[tirage[i] % ALPHABET.length];
            if (i % 4 === 3 && i < longueur - 1) {
                texte += '-';
            }
        }
        return texte;
    }

    document.addEventListener('click', (evenement) => {
        const bouton = evenement.target.closest('[data-parametres-generer]');
        if (!bouton) {
            return;
        }
        const champ = document.querySelector(bouton.getAttribute('data-parametres-generer'));
        if (!champ) {
            return;
        }
        champ.value = motDePasse(12);
        champ.type = 'text';
        const oeil = champ.parentElement.querySelector('[data-voir-mdp]');
        if (oeil) {
            oeil.setAttribute('aria-pressed', 'true');
            oeil.setAttribute('aria-label', 'Masquer le mot de passe');
        }
        champ.focus();
        champ.select();
    });
})();
