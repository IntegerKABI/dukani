// Dukani — script du module Articles (formulaire d'un article) : lignes de variantes ajoutables et photos multiples.
// Chargé d'office après app.js pour les vues de views/articles/. Sans script, le formulaire reste utilisable
// (une variante à la création ; les autres s'ajoutent en modifiant l'article).
(() => {
    'use strict';

    /** Ajoute une ligne vide à partir du modèle ; les prix et le seuil de la dernière ligne sont repris (souvent identiques d'une taille à l'autre). */
    function ajouterVariante(bloc) {
        const modele = bloc.querySelector('template[data-variantes-modele]');
        const corps = bloc.querySelector('[data-variantes-corps]');
        if (!modele || !corps) return null;
        const indice = Number(bloc.dataset.suivant) || corps.children.length;
        bloc.dataset.suivant = String(indice + 1);
        const precedente = corps.lastElementChild;
        corps.insertAdjacentHTML('beforeend', modele.innerHTML.replace(/__i__/g, String(indice)));
        const ligne = corps.lastElementChild;
        if (precedente) {
            ligne.querySelectorAll('[data-copie]').forEach((champ) => {
                const source = precedente.querySelector('[data-copie="' + champ.dataset.copie + '"]');
                if (source) champ.value = source.value;
            });
        }
        return ligne;
    }

    document.addEventListener('click', (ev) => {
        const cible = ev.target instanceof Element ? ev.target : null;
        if (!cible) return;

        const ajout = cible.closest('[data-variante-ajouter]');
        if (ajout) {
            const ligne = ajouterVariante(ajout.closest('[data-variantes]'));
            const premier = ligne && ligne.querySelector('input:not([type="hidden"])');
            if (premier) premier.focus();
            return;
        }

        const retrait = cible.closest('[data-variante-retirer]');
        if (retrait) {
            const bloc = retrait.closest('[data-variantes]');
            retrait.closest('[data-variante]').remove();
            // Un article garde au moins une variante : la dernière ligne retirée est remplacée par une ligne vide.
            if (bloc && !bloc.querySelector('[data-variante]')) ajouterVariante(bloc);
        }
    });

    // Une douchette termine sa lecture par « Entrée » : dans le champ code-barres, on passe au champ suivant
    // au lieu d'envoyer le formulaire à moitié rempli.
    document.addEventListener('keydown', (ev) => {
        const champ = ev.target instanceof Element ? ev.target : null;
        if (ev.key !== 'Enter' || !champ || !champ.matches('[data-code-barres]')) return;
        ev.preventDefault();
        const champs = Array.from(champ.form.querySelectorAll('input:not([type="hidden"]):not([readonly]), select, textarea'));
        const suivant = champs[champs.indexOf(champ) + 1];
        if (suivant) suivant.focus();
    });

    // Import de plusieurs photos : app.js montre la première ; ici on annonce le nombre et on contrôle chaque fichier.
    document.addEventListener('change', (ev) => {
        const champ = ev.target instanceof Element ? ev.target : null;
        if (!champ || !champ.matches('input[type="file"][data-articles-photos]') || !champ.files) return;
        const fichiers = Array.from(champ.files);
        const maximum = Number(champ.dataset.maximum) || 6;
        const tailleMax = Number(champ.dataset.tailleMax) || 0;
        const texte = champ.closest('.depot') && champ.closest('.depot').querySelector('[data-depot-nom]');
        const tropLourd = tailleMax ? fichiers.find((f) => f.size > tailleMax) : null;
        if (tropLourd || fichiers.length > maximum) {
            champ.value = '';
            champ.dispatchEvent(new Event('change', { bubbles: true }));   // app.js efface son aperçu
            window.Dukani.flash('erreur', tropLourd
                ? 'La photo « ' + tropLourd.name + ' » est trop lourde. Maximum : ' + (tailleMax / 1048576).toFixed(0) + ' Mo par photo.'
                : 'Choisissez ' + maximum + ' photo' + (maximum > 1 ? 's' : '') + ' au plus à la fois.');
            return;
        }
        if (texte && fichiers.length > 1) texte.textContent = fichiers.length + ' photos choisies';
    });
})();
