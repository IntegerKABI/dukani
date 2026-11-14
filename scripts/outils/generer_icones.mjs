// Dukani — génère les icônes PNG de la PWA sans GD ni dépendance (Node ≥ 18 : zlib intégré).
// Usage : node scripts/outils/generer_icones.mjs
// Le dessin reprend assets/img/icone.svg (repère de 40 unités) : carré arrondi bleu, D blanc au trait, pastille orange.
// Chaque pixel est échantillonné 4 × 4 fois (bords lissés), puis l'image est écrite en PNG RVBA 8 bits.
import { deflateSync } from 'node:zlib';
import { writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const DOSSIER = join(dirname(fileURLToPath(import.meta.url)), '..', '..', 'assets', 'img');
const BLEU = [0x01, 0x40, 0x86];
const BLANC = [255, 255, 255];
const ORANGE = [0xEE, 0x7E, 0x01];

// Distance d'un point à un segment.
const segment = (x, y, ax, ay, bx, by) => {
    const dx = bx - ax, dy = by - ay;
    const t = Math.max(0, Math.min(1, ((x - ax) * dx + (y - ay) * dy) / (dx * dx + dy * dy)));
    return Math.hypot(x - ax - t * dx, y - ay - t * dy);
};
// Le D : trois segments et un demi-cercle (centre 18.5,20 ; rayon 9.5), trait de 4,4.
const dansD = (x, y) => {
    let d = Math.min(segment(x, y, 12.5, 10.5, 18.5, 10.5), segment(x, y, 12.5, 29.5, 18.5, 29.5), segment(x, y, 12.5, 10.5, 12.5, 29.5));
    if (x >= 18.5) d = Math.min(d, Math.abs(Math.hypot(x - 18.5, y - 20) - 9.5));
    return d <= 2.2;
};
const dansPastille = (x, y) => Math.hypot(x - 20, y - 20) <= 2.7;
const dansCarre = (x, y, rayon) => {
    const qx = Math.abs(x - 20) - (20 - rayon), qy = Math.abs(y - 20) - (20 - rayon);
    return Math.hypot(Math.max(qx, 0), Math.max(qy, 0)) + Math.min(Math.max(qx, qy), 0) <= rayon;
};

/** plein = fond bleu bord à bord, dessin réduit dans la zone sûre (icône « maskable », apple-touch-icon). */
function dessiner(taille, plein) {
    const echelle = plein ? 0.64 : 1;   // zone sûre « maskable » : cercle de 80 % du côté
    const pixels = Buffer.alloc(taille * taille * 4);
    const N = 4;
    for (let py = 0; py < taille; py++) {
        for (let px = 0; px < taille; px++) {
            let r = 0, v = 0, b = 0, a = 0;
            for (let sy = 0; sy < N; sy++) {
                for (let sx = 0; sx < N; sx++) {
                    const x = ((px + (sx + 0.5) / N) / taille) * 40, y = ((py + (sy + 0.5) / N) / taille) * 40;
                    // Coordonnées dans le repère du dessin (réduit autour du centre pour la version pleine).
                    const gx = 20 + (x - 20) / echelle, gy = 20 + (y - 20) / echelle;
                    let couleur = null;
                    if (plein || dansCarre(x, y, 11)) couleur = BLEU;
                    if (couleur && dansD(gx, gy)) couleur = BLANC;
                    if (couleur && dansPastille(gx, gy)) couleur = ORANGE;
                    if (couleur) { r += couleur[0]; v += couleur[1]; b += couleur[2]; a++; }
                }
            }
            const i = (py * taille + px) * 4;
            if (a) { pixels[i] = Math.round(r / a); pixels[i + 1] = Math.round(v / a); pixels[i + 2] = Math.round(b / a); }
            pixels[i + 3] = Math.round((a / (N * N)) * 255);
        }
    }
    return pixels;
}

const TABLE_CRC = Array.from({ length: 256 }, (_, n) => {
    let c = n;
    for (let k = 0; k < 8; k++) c = c & 1 ? 0xEDB88320 ^ (c >>> 1) : c >>> 1;
    return c >>> 0;
});
const crc32 = (tampon) => {
    let c = 0xFFFFFFFF;
    for (const octet of tampon) c = TABLE_CRC[(c ^ octet) & 0xFF] ^ (c >>> 8);
    return (c ^ 0xFFFFFFFF) >>> 0;
};
const bloc = (type, donnees) => {
    const longueur = Buffer.alloc(4);
    longueur.writeUInt32BE(donnees.length);
    const corps = Buffer.concat([Buffer.from(type, 'ascii'), donnees]);
    const crc = Buffer.alloc(4);
    crc.writeUInt32BE(crc32(corps));
    return Buffer.concat([longueur, corps, crc]);
};
function png(taille, pixels) {
    const entete = Buffer.alloc(13);
    entete.writeUInt32BE(taille, 0);
    entete.writeUInt32BE(taille, 4);
    entete[8] = 8;    // 8 bits par canal
    entete[9] = 6;    // RVBA
    const lignes = Buffer.alloc((taille * 4 + 1) * taille);   // chaque ligne précédée de son octet de filtre (0 = aucun)
    for (let y = 0; y < taille; y++) pixels.copy(lignes, y * (taille * 4 + 1) + 1, y * taille * 4, (y + 1) * taille * 4);
    return Buffer.concat([
        Buffer.from([0x89, 0x50, 0x4E, 0x47, 0x0D, 0x0A, 0x1A, 0x0A]),
        bloc('IHDR', entete), bloc('IDAT', deflateSync(lignes, { level: 9 })), bloc('IEND', Buffer.alloc(0)),
    ]);
}

const FICHIERS = [
    ['icone-192.png', 192, false],
    ['icone-512.png', 512, false],
    ['icone-maskable-192.png', 192, true],
    ['icone-maskable-512.png', 512, true],
    ['icone-180.png', 180, true],   // apple-touch-icon : iOS arrondit lui-même un carré plein
];
for (const [nom, taille, plein] of FICHIERS) {
    const image = png(taille, dessiner(taille, plein));
    writeFileSync(join(DOSSIER, nom), image);
    console.log(`${nom} : ${taille} × ${taille}, ${image.length} octets`);
}
