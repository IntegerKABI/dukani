<?php
/**
 * Reçu d'une vente en PDF (une page A5 portrait, 420 × 595 points) : en-tête de la boutique, numéro, date, client,
 * lignes, totaux, paiements reçus et reste à payer. Produit avec core/Pdf.php, sans dépendance ; tous les textes
 * passent par texte_pdf() (polices standard, encodage Windows-1252).
 */
class Recu {
    const LARGEUR = 420;
    const HAUTEUR = 595;
    const MARGE = 28;

    const BLEU = '#014086';
    const ENCRE = '#212529';
    const GRIS = '#555555';
    const BORD = '#C8C8C8';
    const FOND = '#E6ECF3';
    const ROUGE = '#B3261E';

    public static function nomFichier(array $vente): string {
        return 'Recu_' . $vente['numero'];
    }

    /** Le PDF du reçu. $vente : Vente::trouver() ; lignes et paiements sont lus s'ils ne sont pas fournis. */
    public static function pdf(array $vente, ?array $lignes = null, ?array $paiements = null): string {
        $lignes = $lignes ?? Vente::lignes((int) $vente['id']);
        $paiements = $paiements ?? Vente::paiements((int) $vente['id']);
        $boutique = boutique() ?? [];
        $devise = (string) $vente['devise'];
        $pdf = new Pdf(self::LARGEUR, self::HAUTEUR);
        $g = self::MARGE;
        $d = self::LARGEUR - self::MARGE;

        // En-tête : la boutique à gauche, le titre et le numéro à droite.
        self::ecrire($pdf, $g, 44, (string) ($boutique['nom'] ?? config('app_nom')), 'gras', 15, self::BLEU, 'gauche', 230);
        $pdf->texte($d, 44, texte_pdf('REÇU'), 'gras', 16, self::ENCRE, 'droite', 1.2);
        $y = 58;
        $coordonnees = array_filter([
            implode(', ', array_filter([(string) ($boutique['adresse'] ?? ''), (string) ($boutique['ville'] ?? '')])),
            ($boutique['telephone'] ?? '') !== '' ? 'Tél. ' . telephone_affiche($boutique['telephone']) : '',
            (string) ($boutique['email'] ?? ''),
        ]);
        foreach ($coordonnees as $texte) {
            self::ecrire($pdf, $g, $y, $texte, 'normal', 8.5, self::GRIS, 'gauche', 230);
            $y += 11;
        }
        $pdf->texte($d, 58, texte_pdf('N° ' . $vente['numero']), 'gras', 9.5, self::BLEU, 'droite');
        $pdf->texte($d, 70, texte_pdf('Date : ' . date_heure($vente['cree_le'])), 'normal', 8.5, self::GRIS, 'droite');
        if ($vente['statut'] === 'annulee') {
            $pdf->texte($d, 83, texte_pdf('VENTE ANNULÉE'), 'gras', 9, self::ROUGE, 'droite');
        }
        $y = max($y, 88) + 4;
        $pdf->ligne($g, $y, $d, $y, self::BLEU, 1.2);

        // Client à gauche, vendeur et mode de remise à droite.
        $y += 16;
        $pdf->texte($g, $y, 'Client', 'gras', 8, self::GRIS);
        $pdf->texte($d, $y, 'Vendeur', 'gras', 8, self::GRIS, 'droite');
        $y += 13;
        self::ecrire($pdf, $g, $y, $vente['client_nom'] !== '' ? $vente['client_nom'] : 'Client au comptoir', 'gras', 10, self::ENCRE, 'gauche', 210);
        self::ecrire($pdf, $d, $y, (string) ($vente['vendeur'] ?? '—'), 'normal', 9.5, self::ENCRE, 'droite', 140);
        $y += 12;
        if ($vente['client_telephone'] !== '') {
            $pdf->texte($g, $y, texte_pdf(telephone_affiche($vente['client_telephone'])), 'normal', 8.5, self::GRIS);
        }
        $pdf->texte($d, $y, texte_pdf(Vente::MODES_REMISE[$vente['mode_remise']] ?? ''), 'normal', 8.5, self::GRIS, 'droite');

        // Bas de page réservé : totaux, paiements, mentions. Les lignes d'articles se partagent la hauteur restante.
        $totaux = self::totaux($vente);
        $paiements_affiches = array_slice($paiements, 0, 6);
        $hauteur_bas = count($totaux) * 13 + 22 + ($paiements ? 24 + (count($paiements_affiches) + (count($paiements) > 6 ? 1 : 0)) * 11 : 0) + 58;
        $y += 14;
        $x_qte = $d - 150;
        $x_prix = $d - 78;
        $pdf->rectangle($g, $y, $d - $g, 18, self::FOND);
        $pdf->texte($g + 6, $y + 12.5, 'Article', 'gras', 8, self::ENCRE);
        $pdf->texte($x_qte, $y + 12.5, texte_pdf('Qté'), 'gras', 8, self::ENCRE, 'droite');
        $pdf->texte($x_prix, $y + 12.5, 'Prix', 'gras', 8, self::ENCRE, 'droite');
        $pdf->texte($d - 6, $y + 12.5, 'Total', 'gras', 8, self::ENCRE, 'droite');
        $y += 18;

        $place = self::HAUTEUR - $hauteur_bas - $y;
        $n = count($lignes);
        $pas = max(10.0, min(15.0, $n > 0 ? floor($place / $n * 2) / 2 : 15.0));
        // Trop d'articles pour une page : les premiers sont détaillés, les autres réunis sur une dernière ligne.
        $capacite = max(1, (int) floor($place / $pas));
        $detaillees = $n > $capacite ? array_slice($lignes, 0, $capacite - 1) : $lignes;
        $taille = $pas >= 13 ? 9 : 8;
        foreach ($detaillees as $l) {
            $base = $y + $pas - 4;
            $montant = (int) $l['quantite'] * (float) $l['prix_unitaire'];
            self::ecrire($pdf, $g + 6, $base, (string) $l['designation'], 'normal', $taille, self::ENCRE, 'gauche', $x_qte - $g - 34);
            $pdf->texte($x_qte, $base, texte_pdf(nombre($l['quantite'])), 'normal', $taille, self::ENCRE, 'droite');
            $pdf->texte($x_prix, $base, texte_pdf(self::chiffres($l['prix_unitaire'], $devise)), 'normal', $taille, self::ENCRE, 'droite');
            $pdf->texte($d - 6, $base, texte_pdf(self::chiffres($montant, $devise)), 'normal', $taille, self::ENCRE, 'droite');
            $y += $pas;
            $pdf->ligne($g, $y, $d, $y, self::BORD, 0.4);
        }
        if (count($detaillees) < $n) {
            $reste_lignes = array_slice($lignes, count($detaillees));
            $montant = array_sum(array_map(fn($l) => (int) $l['quantite'] * (float) $l['prix_unitaire'], $reste_lignes));
            $base = $y + $pas - 4;
            $pdf->texte($g + 6, $base, texte_pdf('… et ' . pluriel(count($reste_lignes), 'autre article', 'autres articles')), 'italique', $taille, self::GRIS);
            $pdf->texte($x_qte, $base, texte_pdf(nombre(array_sum(array_column($reste_lignes, 'quantite')))), 'normal', $taille, self::ENCRE, 'droite');
            $pdf->texte($d - 6, $base, texte_pdf(self::chiffres($montant, $devise)), 'normal', $taille, self::ENCRE, 'droite');
            $y += $pas;
            $pdf->ligne($g, $y, $d, $y, self::BORD, 0.4);
        }

        // Totaux, alignés à droite.
        $y += 16;
        $x_libelle = $d - 190;
        foreach ($totaux as [$libelle, $valeur, $style]) {
            if ($style === 'fort') {
                $pdf->rectangle($x_libelle - 8, $y - 11, $d - $x_libelle + 8, 17, self::FOND);
            }
            $gras = $style !== '' ? 'gras' : 'normal';
            $couleur = $style === 'alerte' ? self::ROUGE : self::ENCRE;
            $pdf->texte($x_libelle, $y, texte_pdf($libelle), $gras, $style === 'fort' ? 10 : 9, $style === '' ? self::GRIS : $couleur);
            $pdf->texte($d - 6, $y, texte_pdf($valeur), $gras, $style === 'fort' ? 10.5 : 9, $couleur, 'droite');
            $y += $style === 'fort' ? 17 : 13;
        }

        // Paiements reçus : date, moyen, montant dans sa devise.
        if ($paiements) {
            $y += 8;
            $pdf->texte($g, $y, texte_pdf('Paiements reçus'), 'gras', 8.5, self::ENCRE);
            $y += 4;
            $pdf->ligne($g, $y, $d, $y, self::BORD, 0.6);
            $y += 11;
            foreach ($paiements_affiches as $p) {
                $remboursement = $p['sens'] === 'remboursement';
                $texte = date_courte($p['date_paiement']) . ' · ' . (MOYENS_PAIEMENT[$p['moyen']] ?? $p['moyen'])
                       . ($p['reference'] !== '' ? ' · réf. ' . $p['reference'] : '') . ($remboursement ? ' · remboursement' : '')
                       . ($p['recu_par'] === 'livreur' ? ' · reçu par le livreur' : '');
                self::ecrire($pdf, $g, $y, $texte, 'normal', 8.5, self::GRIS, 'gauche', $d - $g - 130);
                $montant = ($remboursement ? '- ' : '') . argent($p['montant'], $p['devise'])
                         . ($p['devise'] !== $devise ? ' (' . argent($p['montant_vente'], $devise) . ')' : '');
                $pdf->texte($d - 6, $y, texte_pdf($montant), 'normal', 8.5, self::ENCRE, 'droite');
                $y += 11;
            }
            if (count($paiements) > 6) {
                $pdf->texte($g, $y, texte_pdf('… et ' . pluriel(count($paiements) - 6, 'autre paiement', 'autres paiements')), 'italique', 8.5, self::GRIS);
            }
        }

        // Pied : mentions de la boutique (RCCM, Id. nat., message), remerciement.
        $bas = self::HAUTEUR - 46;
        $pdf->ligne($g, $bas, $d, $bas, self::BORD, 0.6);
        $pdf->texte(self::LARGEUR / 2, $bas + 14, 'Merci de votre confiance.', 'gras', 9, self::ENCRE, 'centre');
        if (($boutique['mentions_recu'] ?? '') !== '') {
            self::ecrire($pdf, self::LARGEUR / 2, $bas + 26, (string) $boutique['mentions_recu'], 'normal', 7.5, self::GRIS, 'centre', $d - $g);
        }
        $pdf->texte(self::LARGEUR / 2, $bas + 37, texte_pdf('Reçu ' . $vente['numero'] . ' · édité le ' . date_heure(date('Y-m-d H:i:s'))), 'normal', 7, self::GRIS, 'centre');

        return $pdf->sortie(texte_pdf('Reçu ' . $vente['numero'] . ' — ' . ($boutique['nom'] ?? '')));
    }

    /** Lignes de totaux du reçu : [libellé, valeur, style] ; style « fort » (total, reste), « alerte » ou vide. */
    public static function totaux(array $vente): array {
        $devise = (string) $vente['devise'];
        $t = [['Sous-total', argent($vente['sous_total'], $devise), '']];
        if ((float) $vente['remise'] > 0) {
            $t[] = ['Remise', '- ' . argent($vente['remise'], $devise), ''];
        }
        if ((float) $vente['frais_livraison'] > 0) {
            $t[] = ['Frais de livraison', argent($vente['frais_livraison'], $devise), ''];
        }
        $t[] = ['Total', argent($vente['total'], $devise), 'fort'];
        if (Vente::retoursMarchandises($vente) > 0) {
            $t[] = ['Retours', '- ' . argent(Vente::retoursMarchandises($vente), $devise), ''];
        }
        if (Vente::fraisLivraisonAnnules($vente) > 0) {
            $t[] = ['Frais de livraison annulés', '- ' . argent(Vente::fraisLivraisonAnnules($vente), $devise), ''];
        }
        $t[] = ['Payé', argent($vente['montant_encaisse'], $devise), ''];
        if ((float) $vente['montant_rembourse'] > 0) {
            $t[] = ['Remboursé', '- ' . argent($vente['montant_rembourse'], $devise), ''];
        }
        $reste = Vente::reste($vente);
        $t[] = $reste < -0.004
            ? ['À rembourser au client', argent(-$reste, $devise), 'alerte']
            : ['Reste à payer', argent($reste, $devise), $reste > 0.004 ? 'alerte' : 'fort'];
        return $t;
    }

    /** Montant d'une colonne de chiffres, sans le symbole de la devise (il figure dans les totaux). */
    private static function chiffres($montant, string $devise): string {
        $montant = (float) $montant;
        return nombre($montant, ($devise === 'CDF' || abs($montant - round($montant)) < 0.005) ? 0 : 2);
    }

    /** Écrit un texte sur une ligne, raccourci par « … » s'il dépasse $largeur_max. */
    private static function ecrire(Pdf $pdf, float $x, float $y, string $texte, string $police, float $taille, string $couleur,
                                   string $alignement, float $largeur_max): void {
        $texte = texte_pdf(trim($texte));
        if ($pdf->largeur($texte, $police, $taille) > $largeur_max) {
            while (mb_strlen($texte) > 1 && $pdf->largeur($texte . '…', $police, $taille) > $largeur_max) {
                $texte = mb_substr($texte, 0, -1);
            }
            $texte = rtrim($texte) . '…';
        }
        $pdf->texte($x, $y, $texte, $police, $taille, $couleur, $alignement);
    }
}
