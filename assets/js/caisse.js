// Caisse : montant reçu d'un transfert affiché avant validation, écart de clôture calculé pendant la saisie.
// Le serveur refait les deux calculs : ceux-ci ne servent qu'à montrer le résultat avant d'envoyer.
(() => {
    'use strict';

    const arrondi = (n) => Math.round(n * 100) / 100;

    // ---------------------------------------------------------------- Transfert entre caisses (form[data-transfert])
    const majTransfert = (form) => {
        const source = form.querySelector('[name="source_id"]');
        const destination = form.querySelector('[name="destination_id"]');
        const recu = form.querySelector('[data-transfert-recu]');
        const blocTaux = form.querySelector('[data-transfert-taux]');
        if (!source || !destination || !recu) return;
        const de = source.selectedOptions[0] ? source.selectedOptions[0].dataset.devise : '';
        const vers = destination.selectedOptions[0] ? destination.selectedOptions[0].dataset.devise : '';
        const differentes = de !== '' && vers !== '' && de !== vers;
        // Le taux n'a de sens qu'entre deux devises : inutile de le montrer sinon.
        if (blocTaux) blocTaux.hidden = !differentes;
        const montant = Dukani.nombre(form.querySelector('[name="montant"]').value);
        const taux = Dukani.nombre(form.querySelector('[name="taux"]').value);
        if (source.value === destination.value) {
            recu.textContent = 'choisissez deux caisses différentes';
        } else if (montant <= 0 || (differentes && taux <= 0)) {
            recu.textContent = '—';
        } else {
            const arrive = differentes ? (de === 'USD' ? montant * taux : montant / taux) : montant;
            recu.textContent = Dukani.argent(arrondi(arrive), vers);
        }
    };

    // ---------------------------------------------------------------- Clôture (form[data-cloture])
    const majEcart = (form) => {
        const champ = form.querySelector('[name="montant_compte"]');
        const sortie = form.querySelector('[data-cloture-ecart]');
        const justification = form.querySelector('[name="justification"]');
        if (!champ || !sortie) return;
        sortie.classList.remove('texte-succes', 'texte-alerte', 'texte-danger');
        if (champ.value.trim() === '') {
            sortie.textContent = 'Saisissez le montant compté';
            if (justification) justification.required = false;
            return;
        }
        const ecart = arrondi(Dukani.nombre(champ.value) - parseFloat(form.dataset.theorique || '0'));
        const devise = form.dataset.devise || 'USD';
        if (ecart === 0) {
            sortie.textContent = 'Aucun écart';
            sortie.classList.add('texte-succes');
        } else if (ecart > 0) {
            sortie.textContent = 'Excédent de ' + Dukani.argent(ecart, devise);
            sortie.classList.add('texte-alerte');
        } else {
            sortie.textContent = 'Manque de ' + Dukani.argent(-ecart, devise);
            sortie.classList.add('texte-danger');
        }
        // Un écart sans justification serait refusé par le serveur : autant le dire avant l'envoi.
        if (justification) justification.required = ecart !== 0;
    };

    const maj = (cible) => {
        if (!cible || !cible.closest) return;
        const transfert = cible.closest('form[data-transfert]');
        if (transfert) majTransfert(transfert);
        const cloture = cible.closest('form[data-cloture]');
        if (cloture) majEcart(cloture);
    };
    document.addEventListener('input', (e) => maj(e.target));
    document.addEventListener('change', (e) => maj(e.target));
    document.querySelectorAll('form[data-transfert]').forEach(majTransfert);
    document.querySelectorAll('form[data-cloture]').forEach(majEcart);
})();
