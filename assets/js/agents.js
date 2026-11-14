// Agents : total dû d'une rémunération (base + primes + commissions − retenues) affiché pendant la saisie.
// Le serveur refait le calcul : celui-ci ne sert qu'à montrer le résultat avant d'envoyer.
(() => {
    'use strict';

    const majTotal = (form) => {
        const sortie = form.querySelector('[data-remuneration-total]');
        if (!sortie) return;
        const somme = (selecteur) => Array.from(form.querySelectorAll(selecteur)).reduce((total, champ) => total + Dukani.nombre(champ.value), 0);
        const total = Math.round((somme('[data-remuneration-plus]') - somme('[data-remuneration-moins]')) * 100) / 100;
        const devise = form.querySelector('[data-remuneration-devise]');
        sortie.textContent = Dukani.argent(total, devise ? devise.value : 'USD');
        sortie.classList.toggle('texte-danger', total <= 0);
    };

    const maj = (e) => {
        const form = e.target.closest ? e.target.closest('form[data-remuneration]') : null;
        if (form) majTotal(form);
    };
    document.addEventListener('input', maj);
    document.addEventListener('change', maj);
    document.querySelectorAll('form[data-remuneration]').forEach(majTotal);
})();
