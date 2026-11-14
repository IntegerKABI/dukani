<?php
/**
 * Synthèse PDF d'une page (A4 portrait, 595 × 842 points) des indicateurs d'une période : mêmes chiffres et mêmes
 * définitions que l'écran Rapports (Rapport::synthese). Aucune écriture, aucune dépendance : core/Pdf.php.
 *
 * Les polices standard du PDF ne connaissent que l'encodage Windows-1252 : tous les textes passent par ecrire(),
 * qui applique texte_pdf() et remplace le signe « − » par un trait d'union.
 */
class Synthese {
    const LARGEUR = 595;
    const HAUTEUR = 842;
    const MARGE = 36;
    const COLONNE = 252;           // deux colonnes de 252 points séparées par 19 points
    const BAS = 800;               // plus rien n'est écrit sous cette ligne (pied de page)

    const BLEU = '#014086';
    const NUIT = '#0A2540';
    const ORANGE = '#EE7E01';
    const ENCRE = '#212529';
    const GRIS = '#555555';
    const BORD = '#DDDDDD';
    const FOND = '#F1F1F1';
    const DANGER = '#B42318';

    private Pdf $pdf;
    private float $x = self::MARGE;
    private float $y = 0;

    /**
     * Contenu du PDF. $periode : résultat de periode_saisie(). $couts : la personne a couts.voir (marge, résultat et
     * valeur du stock ne figurent que dans ce cas). $donnees : résultat de Rapport::synthese() s'il est déjà calculé.
     */
    public static function pdf(array $periode, bool $couts, ?array $donnees = null): string {
        $synthese = new self();
        return $synthese->composer($periode, $donnees ?? Rapport::synthese($periode['du'], $periode['au'], $couts), $couts);
    }

    private function composer(array $periode, array $d, bool $couts): string {
        $this->pdf = new Pdf(self::LARGEUR, self::HAUTEUR);
        $p = $d['devise'];
        $boutique = boutique();
        $this->entete((string) ($boutique['nom'] ?? 'Boutique'), $periode, $p);

        // ---------------------------------------------------------------- Colonne de gauche : activité et résultat
        $this->x = self::MARGE;
        $this->y = 122;
        $v = $d['ventes'];
        $this->titre('Ventes (montant vendu)');
        $this->valeur('Montant vendu', argent($v['montant'], $p), true);
        $this->valeur('Nombre de ventes', nombre($v['nombre']));
        $this->valeur('Panier moyen', argent($v['panier_moyen'], $p));
        foreach ($v['par_devise'] as $devise => $x) {
            $this->valeur('dont ventes en ' . $devise . ' (' . nombre($x['nombre']) . ')', argent($x['montant'], $devise));
        }
        $this->note(Rapport::DEFINITIONS['ventes']);

        $e = $d['encaissements'];
        $this->titre('Encaissements');
        $this->valeur('Encaissé net', argent($e['net'], $p), true);
        $this->valeur('Encaissements', argent($e['encaisse'], $p));
        $this->valeur('Remboursements', '- ' . argent($e['rembourse'], $p));
        foreach (MOYENS_PAIEMENT as $moyen => $libelle) {
            if (abs($e['par_moyen'][$moyen] ?? 0) >= 0.005) {
                $this->valeur('dont ' . mb_strtolower($libelle), argent($e['par_moyen'][$moyen], $p));
            }
        }
        $this->valeur('Reçu en caisse', argent($e['par_recepteur']['caisse'], $p));
        $this->valeur('Reçu par un livreur', argent($e['par_recepteur']['livreur'], $p));
        $this->note(Rapport::DEFINITIONS['encaissements']);

        if ($couts && $d['marge'] !== null && $d['resultat'] !== null) {
            $m = $d['marge'];
            $this->titre('Marge commerciale');
            $this->valeur('Chiffre net des articles sortis', argent($m['ca'], $p));
            $this->valeur('Coût des articles vendus', '- ' . argent($m['cout'], $p));
            if ($m['pertes_retours']['quantite'] > 0) {
                $this->valeur('dont pertes sur retours endommagés (' . nombre($m['pertes_retours']['quantite']) . ')', argent($m['pertes_retours']['cout'], $p));
            }
            $this->valeur('Marge commerciale', argent($m['marge'], $p), true, $m['marge'] < 0 ? self::DANGER : null);
            $this->valeur('Taux de marge', $m['taux'] === null ? '-' : nombre($m['taux'], 1) . ' %');
            $this->valeur('Frais de livraison facturés (hors marge)', argent($m['frais_livraison'], $p));
            $this->note(Rapport::DEFINITIONS['marge']);

            $r = $d['resultat'];
            $this->titre('Résultat de gestion estimé');
            $this->valeur('Marge commerciale', argent($m['marge'], $p));
            $this->valeur('Dépenses (' . nombre($r['depenses_nombre']) . ')', '- ' . argent($r['depenses'], $p));
            $this->valeur('Rémunérations (' . nombre($r['remunerations_nombre']) . ')', '- ' . argent($r['remunerations'], $p));
            $this->valeur('Résultat estimé', argent($r['resultat'], $p), true, $r['resultat'] < 0 ? self::DANGER : null);
            $this->note(Rapport::DEFINITIONS['resultat']);
        }

        // ---------------------------------------------------------------- Colonne de droite : soldes à ce jour
        $this->x = self::MARGE + self::COLONNE + 19;
        $this->y = 122;
        $t = $d['tresorerie'];
        $this->titre('Trésorerie (soldes à cet instant)');
        $caisses = array_values(array_filter($t['caisses'], fn($c) => $c['actif'] || abs((float) $c['solde']) >= 0.005));
        foreach (array_slice($caisses, 0, 6) as $c) {
            $this->valeur($c['nom'], argent($c['solde'], $c['devise']));
        }
        if (count($caisses) > 6) {
            $this->valeur('et ' . (count($caisses) - 6) . ' autre(s) caisse(s) ou compte(s)', '');
        }
        foreach ($t['par_devise'] as $devise => $solde) {
            $this->valeur('Total en ' . $devise, argent($solde, $devise), true);
        }
        $this->valeur('Total réuni au taux du jour (' . nombre($t['taux_jour']) . ' FC pour 1 $)', argent($t['total_jour'], $p));
        $mv = $t['mouvements'];
        $this->valeur('Entrées de la période (activité)', argent($mv['entrees'], $p));
        $this->valeur('Sorties de la période (activité)', '- ' . argent($mv['sorties'], $p));
        $this->valeur('Apports du propriétaire', argent($mv['apports'], $p));
        $this->valeur('Retraits du propriétaire', '- ' . argent($mv['retraits'], $p));
        $this->note(Rapport::DEFINITIONS['tresorerie_total']);

        $c = $d['creances'];
        $this->titre('Créances et dettes (à ce jour)');
        $this->valeur('Clients : restes à payer (' . nombre($c['clients']['nombre']) . ')', Rapport::texteDevises($c['clients']['par_devise']), true);
        if ($c['clients']['en_attente']['nombre'] > 0) {
            $this->valeur('dont commandes en attente de confirmation', Rapport::texteDevises($c['clients']['en_attente']['par_devise']));
        }
        $this->valeur('À rembourser aux clients (' . nombre($c['a_rembourser']['nombre']) . ')', Rapport::texteDevises($c['a_rembourser']['par_devise']));
        $this->valeur('Fournisseurs : restes dus (' . nombre($c['fournisseurs']['nombre']) . ')', Rapport::texteDevises($c['fournisseurs']['par_devise']), true);
        $this->valeur('Rémunérations à payer (' . nombre($c['remunerations']['nombre']) . ')', Rapport::texteDevises($c['remunerations']['par_devise']));
        $this->valeur('Dépenses à payer (' . nombre($c['depenses']['nombre']) . ')', Rapport::texteDevises($c['depenses']['par_devise']));
        $this->valeur('Argent chez les livreurs', Rapport::texteDevises($c['livreurs']['par_devise']));
        $this->note('Soldes à ce jour, dans la devise de chaque document : ils ne dépendent pas de la période.');

        $s = $d['stocks'];
        $this->titre('Activité et stocks');
        $this->valeur('Stocks faibles / dont ruptures', nombre($s['faibles']) . ' / ' . nombre($s['ruptures']));
        $this->valeur('Livraisons en attente', nombre(count($s['livraisons'])));
        $this->valeur('Réceptions attendues', nombre(count($s['appros'])));
        if ($couts && $s['valeur'] !== null) {
            $this->valeur('Valeur du stock (' . nombre($s['valeur']['pieces']) . ' pièces)', argent($s['valeur']['valeur'], $p));
        }
        foreach (array_slice($s['meilleures_ventes'], 0, 3) as $i => $mvt) {
            $this->valeur(($i + 1) . '. ' . designation_variante($mvt) . ' (' . nombre($mvt['quantite']) . ')', argent($mvt['chiffre'], $p));
        }
        $this->note(Rapport::DEFINITIONS['meilleures_ventes']);

        $l = $d['livreurs'];
        $this->titre('Livreurs');
        $this->valeur('Livraisons livrées / en échec (période)', nombre($l['livrees']) . ' / ' . nombre($l['echecs']));
        $this->valeur('Encaissé par les livreurs (période)', Rapport::texteDevises($l['encaisse_par_devise']));
        $this->valeur('Reversé à la caisse (période)', Rapport::texteDevises($l['reverse_par_devise']));
        $this->valeur('Reste à reverser à ce jour', Rapport::texteDevises($l['reste_par_devise']), true);
        $restes = array_values(array_filter($l['lignes'], fn($x) => abs($x['reste']) >= 0.005));
        foreach (array_slice($restes, 0, 4) as $x) {
            $this->valeur('  ' . $x['livreur'], argent($x['reste'], $x['devise']));
        }

        $this->pied();
        return $this->pdf->sortie('Synthèse de gestion - ' . ($boutique['nom'] ?? '') . ' - ' . $periode['libelle']);
    }

    // ------------------------------------------------------------------ Éléments de la page

    private function entete(string $boutique, array $periode, string $devise): void {
        $droite = self::LARGEUR - self::MARGE;
        $this->pdf->rectangle(0, 0, self::LARGEUR, 88, self::NUIT);
        $this->pdf->rectangle(self::MARGE, 26, 4, 38, self::ORANGE);
        $this->pdf->texteAjuste(self::MARGE + 14, 44, texte_pdf($boutique), 'gras', 18, 270, '#FFFFFF', 'gauche');
        $this->ecrire(self::MARGE + 14, 61, 'Synthèse de gestion', 'normal', 10.5, '#C9D6E6');
        // Dates libres : le libellé EST déjà « Du … au … », on ne le répète pas.
        $libre = ($periode['cle'] ?? '') === 'libre';
        $this->ecrire($droite, 38, $libre ? 'Période choisie' : $periode['libelle'], 'gras', 11.5, '#FFFFFF', 'droite');
        $this->ecrire($droite, 52, 'Du ' . date_courte($periode['du']) . ' au ' . date_courte($periode['au']), 'normal', 9, '#C9D6E6', 'droite');
        $this->ecrire($droite, 65, 'Éditée le ' . date_heure(date('Y-m-d H:i:s')), 'normal', 9, '#C9D6E6', 'droite');
        $this->pdf->rectangle(0, 88, self::LARGEUR, 22, self::FOND);
        $this->ecrire(self::MARGE, 102.5, 'Totaux en ' . $devise . ' (' . (DEVISES[$devise] ?? $devise) . '), chaque opération convertie à son propre taux, '
            . 'jamais au taux du jour. Soldes et dettes : dans leur devise.', 'normal', 7.5, self::GRIS);
    }

    private function pied(): void {
        $y = self::HAUTEUR - 30;
        $this->pdf->ligne(self::MARGE, $y, self::LARGEUR - self::MARGE, $y, self::BORD, 0.8);
        $this->ecrire(self::MARGE, $y + 12, (string) config('app_nom') . ' - synthèse de gestion : une estimation pour piloter la boutique, pas un résultat comptable.',
            'italique', 7.5, self::GRIS);
        $this->ecrire(self::LARGEUR - self::MARGE, $y + 12, 'Page 1/1', 'normal', 7.5, self::GRIS, 'droite');
    }

    /** Titre d'un bloc d'indicateurs, souligné. */
    private function titre(string $texte): void {
        if ($this->y > self::BAS - 40) {
            return;
        }
        $this->y += 19;
        $this->ecrire($this->x, $this->y, mb_strtoupper($texte), 'gras', 8.5, self::BLEU);
        $this->y += 4.5;
        $this->pdf->ligne($this->x, $this->y, $this->x + self::COLONNE, $this->y, self::BLEU, 0.8);
        $this->y += 2.5;
    }

    /** Une ligne « libellé … valeur ». $fort : chiffre principal du bloc. Le libellé est raccourci s'il toucherait la valeur. */
    private function valeur(string $libelle, string $valeur, bool $fort = false, ?string $couleur = null): void {
        if ($this->y > self::BAS - 12) {
            return;
        }
        $this->y += 12.5;
        $taille = $fort ? 9.5 : 8.5;
        $valeur = $this->propre($valeur);
        $place = self::COLONNE - $this->pdf->largeur($valeur, 'gras', $taille) - 8;
        $this->ecrire($this->x, $this->y, $this->raccourcir($libelle, $fort ? 'gras' : 'normal', 8.5, $place), $fort ? 'gras' : 'normal', 8.5, $fort ? self::ENCRE : self::GRIS);
        $this->ecrire($this->x + self::COLONNE, $this->y, $valeur, 'gras', $taille, $couleur ?? self::ENCRE, 'droite');
    }

    /** Définition de l'indicateur, en petit, sur autant de lignes qu'il faut. */
    private function note(string $texte): void {
        $this->y += 3;
        foreach ($this->couper($this->propre($texte), 'italique', 6.6, self::COLONNE) as $ligne) {
            if ($this->y > self::BAS - 8) {
                return;
            }
            $this->y += 7.8;
            $this->pdf->texte($this->x, $this->y, $ligne, 'italique', 6.6, self::GRIS);
        }
    }

    // ------------------------------------------------------------------ Texte

    /** Texte sûr pour les polices standard du PDF (Windows-1252). */
    private function propre(string $texte): string {
        return texte_pdf(str_replace(['−', '…', '’', '«', '»', 'œ'], ['-', '...', "'", '"', '"', 'oe'], $texte));
    }

    private function ecrire(float $x, float $y, string $texte, string $police, float $taille, string $couleur, string $alignement = 'gauche'): void {
        $this->pdf->texte($x, $y, $this->propre($texte), $police, $taille, $couleur, $alignement);
    }

    /** Coupe un texte en lignes qui tiennent dans $largeur points. */
    private function couper(string $texte, string $police, float $taille, float $largeur): array {
        $lignes = [];
        $courante = '';
        foreach (explode(' ', $texte) as $mot) {
            $essai = $courante === '' ? $mot : $courante . ' ' . $mot;
            if ($courante !== '' && $this->pdf->largeur($essai, $police, $taille) > $largeur) {
                $lignes[] = $courante;
                $courante = $mot;
            } else {
                $courante = $essai;
            }
        }
        if ($courante !== '') {
            $lignes[] = $courante;
        }
        return $lignes;
    }

    /** Raccourcit un libellé (« Chemise blanche — M / Bl... ») pour qu'il tienne dans $largeur points. */
    private function raccourcir(string $texte, string $police, float $taille, float $largeur): string {
        $texte = $this->propre($texte);
        if ($this->pdf->largeur($texte, $police, $taille) <= $largeur) {
            return $texte;
        }
        while (mb_strlen($texte) > 1 && $this->pdf->largeur($texte . '...', $police, $taille) > $largeur) {
            $texte = mb_substr($texte, 0, -1);
        }
        return rtrim($texte) . '...';
    }
}
