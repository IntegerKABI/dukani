// Dukani pour Windows — comportement des écrans locaux (réglage de l'adresse, boutique injoignable).
// Ces pages reçoivent leurs données par l'adresse (?adresse=…&message=…) et parlent au processus principal par
// window.dukaniBureau (prechargement.js).
(() => {
    'use strict';

    const parametres = new URLSearchParams(window.location.search);
    const pont = window.dukaniBureau;
    const impose = parametres.get('impose') === '1';

    // ---- Écran de réglage
    const formulaire = document.getElementById('reglage');
    if (formulaire) {
        const champ = document.getElementById('adresse');
        const message = document.getElementById('message');
        const bouton = document.getElementById('valider');
        champ.value = parametres.get('adresse') || '';

        const dire = (texte) => {
            message.textContent = texte;
            message.hidden = texte === '';
        };
        dire(parametres.get('message') || '');

        if (impose) {
            champ.readOnly = true;
            bouton.hidden = true;
            document.getElementById('impose').hidden = false;
        }

        formulaire.addEventListener('submit', async (evenement) => {
            evenement.preventDefault();
            if (!pont || impose) {
                return;
            }
            bouton.disabled = true;
            dire('');
            const reponse = await pont.enregistrer(champ.value);
            if (!reponse || !reponse.ok) {
                dire((reponse && reponse.message) || 'L\'adresse n\'a pas pu être enregistrée.');
                bouton.disabled = false;
                champ.focus();
            }
        });
    }

    // ---- Écran « boutique injoignable »
    const reessayer = document.getElementById('reessayer');
    if (reessayer) {
        document.getElementById('adresse-affichee').textContent = parametres.get('adresse') || '(aucune)';
        const detail = document.getElementById('detail');
        if (parametres.get('detail')) {
            detail.textContent = 'Détail technique : ' + parametres.get('detail');
            detail.hidden = false;
        }
        const changer = document.getElementById('changer');
        reessayer.addEventListener('click', () => {
            reessayer.disabled = true;
            if (pont) {
                pont.reessayer();
            }
        });
        changer.addEventListener('click', () => pont && pont.changer());
        // Dès que la connexion revient, on réessaie tout seul.
        window.addEventListener('online', () => pont && pont.reessayer());
    }
})();
