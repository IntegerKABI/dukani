// Pont entre les pages LOCALES de l'enveloppe (pages/reglage.html, pages/injoignable.html) et le processus principal.
// Rien n'est exposé au site distant : la fonction n'existe que sur une page chargée depuis le disque, et main.js
// revérifie l'origine de chaque message.
'use strict';

const { contextBridge, ipcRenderer } = require('electron');

if (window.location.protocol === 'file:') {
    contextBridge.exposeInMainWorld('dukaniBureau', {
        /** Enregistre l'adresse de l'instance puis l'ouvre. Renvoie { ok, message }. */
        enregistrer: (adresse) => ipcRenderer.invoke('dukani:enregistrer', String(adresse || '')),
        /** Recharge l'instance après une panne. */
        reessayer: () => ipcRenderer.invoke('dukani:reessayer'),
        /** Revient à l'écran de réglage de l'adresse. */
        changer: () => ipcRenderer.invoke('dukani:changer'),
    });
}
