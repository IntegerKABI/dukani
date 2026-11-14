<?php
/**
 * Petit générateur de PDF d'une page, sans dépendance : polices standard Helvetica (accents via WinAnsi),
 * texte (droit, incliné ou en arc), traits, rectangles, cercles, courbes, QR code et encre à travers un masque PNG
 * (signature). Coordonnées en points depuis le coin HAUT gauche.
 */
class Pdf {
    const POLICES = ['normal' => 'Helvetica', 'gras' => 'Helvetica-Bold', 'italique' => 'Helvetica-Oblique'];

    // Chasses des caractères 32 à 126 (millièmes de la taille), d'après les métriques Adobe.
    const CHASSES = [
        'normal' => '278 278 355 556 556 889 667 191 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 '
                  . '278 278 584 584 584 556 1015 667 667 722 722 667 611 778 722 278 500 667 556 833 722 778 667 778 722 667 '
                  . '611 722 667 944 667 667 611 278 278 278 469 556 333 556 556 500 556 556 278 556 556 222 222 500 222 833 '
                  . '556 556 556 556 333 500 278 556 500 722 500 500 500 334 260 334 584',
        'gras'   => '278 333 474 556 556 889 722 238 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 '
                  . '333 333 584 584 584 611 975 722 722 722 722 667 611 778 722 278 556 722 611 833 722 778 667 778 722 667 '
                  . '611 722 667 944 667 667 611 333 278 333 584 556 333 556 611 556 611 556 333 611 611 278 278 556 278 889 '
                  . '611 611 611 611 389 556 333 611 556 778 556 556 500 389 280 389 584',
    ];

    // Lettres accentuées (Windows-1252) : même chasse que la lettre de base.
    const BASES = "\xC0A\xC1A\xC2A\xC4A\xC7C\xC8E\xC9E\xCAE\xCBE\xCEI\xCFI\xD4O\xD6O\xD9U\xDAU\xDBU\xDCU"
                . "\xE0a\xE1a\xE2a\xE4a\xE7c\xE8e\xE9e\xEAe\xEBe\xECi\xEDi\xEEi\xEFi\xF4o\xF6o\xF9u\xFAu\xFBu\xFCu\xFFy";

    private string $flux = '';
    private array $chasses = [];
    private array $images = [];

    public function __construct(private float $largeur = 842, private float $hauteur = 595) {
        foreach (self::CHASSES as $police => $liste) {
            $this->chasses[$police] = array_combine(range(32, 126), array_map('intval', explode(' ', $liste)));
        }
    }

    /** Largeur d'un texte en points. */
    public function largeur(string $texte, string $police, float $taille, float $espacement = 0): float {
        $table = $this->chasses[$police === 'gras' ? 'gras' : 'normal'];
        $octets = $this->encoder($texte);
        $total = 0;
        for ($i = 0, $n = strlen($octets); $i < $n; $i++) {
            $c = $octets[$i];
            $base = strpos(self::BASES, $c);
            if ($base !== false && $base % 2 === 0) {
                $c = self::BASES[$base + 1];
            }
            $total += $table[ord($c)] ?? ["\x97" => 1000, "\xB7" => 278][$c] ?? 556;   // tiret long, point médian
        }
        return $total * $taille / 1000 + strlen($octets) * $espacement;
    }

    /** Texte sur la ligne de base $y ; $x est le bord gauche, le centre ou le bord droit selon $alignement. */
    public function texte(float $x, float $y, string $texte, string $police, float $taille, string $couleur,
                          string $alignement = 'gauche', float $espacement = 0): void {
        $l = $this->largeur($texte, $police, $taille, $espacement);
        $x -= ['gauche' => 0, 'centre' => $l / 2, 'droite' => $l][$alignement];
        $f = array_search($police, array_keys(self::POLICES), true) + 1;
        $this->flux .= sprintf("BT /F%d %.2F Tf %.2F Tc %s rg %.2F %.2F Td (%s) Tj ET\n",
            $f, $taille, $espacement, $this->rvb($couleur), $x, $this->hauteur - $y, $this->echapper($texte));
    }

    /** Comme texte(), en réduisant la taille jusqu'à tenir dans $largeur_max. */
    public function texteAjuste(float $x, float $y, string $texte, string $police, float $taille, float $largeur_max,
                                string $couleur, string $alignement = 'centre'): void {
        while ($taille > 8 && $this->largeur($texte, $police, $taille) > $largeur_max) {
            $taille -= 0.5;
        }
        $this->texte($x, $y, $texte, $police, $taille, $couleur, $alignement);
    }

    public function ligne(float $x1, float $y1, float $x2, float $y2, string $couleur, float $epaisseur): void {
        $this->flux .= sprintf("%s RG %.2F w %.2F %.2F m %.2F %.2F l S\n", $this->rvb($couleur), $epaisseur,
            $x1, $this->hauteur - $y1, $x2, $this->hauteur - $y2);
    }

    /** Rectangle plein si $epaisseur vaut 0, sinon son contour. */
    public function rectangle(float $x, float $y, float $l, float $h, string $couleur, float $epaisseur = 0): void {
        $boite = sprintf('%.2F %.2F %.2F %.2F re', $x, $this->hauteur - $y - $h, $l, $h);
        $this->flux .= $epaisseur > 0
            ? sprintf("%s RG %.2F w %s S\n", $this->rvb($couleur), $epaisseur, $boite)
            : sprintf("%s rg %s f\n", $this->rvb($couleur), $boite);
    }

    /** Disque plein si $epaisseur vaut 0, sinon son contour. */
    public function cercle(float $cx, float $cy, float $r, string $couleur, float $epaisseur = 0): void {
        $k = 0.5523 * $r;
        $this->debutChemin($cx + $r, $cy);
        $this->courbeVers($cx + $r, $cy + $k, $cx + $k, $cy + $r, $cx, $cy + $r);
        $this->courbeVers($cx - $k, $cy + $r, $cx - $r, $cy + $k, $cx - $r, $cy);
        $this->courbeVers($cx - $r, $cy - $k, $cx - $k, $cy - $r, $cx, $cy - $r);
        $this->courbeVers($cx + $k, $cy - $r, $cx + $r, $cy - $k, $cx + $r, $cy);
        $this->flux .= $epaisseur > 0
            ? sprintf("%s RG %.2F w S\n", $this->rvb($couleur), $epaisseur)
            : $this->rvb($couleur) . " rg f\n";
    }

    /**
     * Texte courbé le long d'un cercle de centre ($cx, $cy) : en haut (lu de gauche à droite, lettres vers l'extérieur,
     * $r = rayon de la ligne de base) ou en bas (lettres vers le centre, $r = rayon de la ligne de base, sous le texte).
     * Le texte est centré sur le sommet ou sur le bas du cercle. Sert au sceau.
     */
    public function texteCourbe(float $cx, float $cy, float $r, string $texte, string $police, float $taille,
                                string $couleur, bool $en_haut = true, float $espacement = 0): void {
        $lettres = mb_str_split($texte);
        $chasses = array_map(fn($c) => $this->largeur($c, $police, $taille) + $espacement, $lettres);
        $ouverture = (array_sum($chasses) - $espacement) / $r;
        $angle = $en_haut ? M_PI / 2 + $ouverture / 2 : 3 * M_PI / 2 - $ouverture / 2;
        $f = array_search($police, array_keys(self::POLICES), true) + 1;
        $cy = $this->hauteur - $cy;
        foreach ($lettres as $i => $c) {
            $milieu = $angle + ($en_haut ? -1 : 1) * ($chasses[$i] - $espacement) / 2 / $r;
            $rotation = $milieu + ($en_haut ? -M_PI / 2 : M_PI / 2);
            [$cos, $sin] = [cos($rotation), sin($rotation)];
            // Départ de la lettre : son milieu sur le cercle, reculé d'une demi-chasse le long de la tangente.
            $x0 = $cx + $r * cos($milieu) - $cos * ($chasses[$i] - $espacement) / 2;
            $y0 = $cy + $r * sin($milieu) - $sin * ($chasses[$i] - $espacement) / 2;
            $this->flux .= sprintf("BT /F%d %.2F Tf %s rg %.4F %.4F %.4F %.4F %.2F %.2F Tm (%s) Tj ET\n",
                $f, $taille, $this->rvb($couleur), $cos, $sin, -$sin, $cos, $x0, $y0, $this->echapper($c));
            $angle += ($en_haut ? -1 : 1) * $chasses[$i] / $r;
        }
    }

    public function debutChemin(float $x, float $y): void {
        $this->flux .= sprintf("%.2F %.2F m ", $x, $this->hauteur - $y);
    }

    public function ligneVers(float $x, float $y): void {
        $this->flux .= sprintf("%.2F %.2F l ", $x, $this->hauteur - $y);
    }

    public function courbeVers(float $x1, float $y1, float $x2, float $y2, float $x, float $y): void {
        $this->flux .= sprintf("%.2F %.2F %.2F %.2F %.2F %.2F c ", $x1, $this->hauteur - $y1,
            $x2, $this->hauteur - $y2, $x, $this->hauteur - $y);
    }

    /**
     * Texte centré sur ($x, $y), incliné de $angle degrés (sens inverse des aiguilles d'une montre) : filigrane.
     */
    public function texteIncline(float $x, float $y, string $texte, string $police, float $taille, string $couleur,
                                 float $angle, float $espacement = 0): void {
        $l = $this->largeur($texte, $police, $taille, $espacement);
        [$cos, $sin] = [cos(deg2rad($angle)), sin(deg2rad($angle))];
        // Départ de la ligne de base pour que le milieu du texte (et de sa hauteur de capitale) tombe sur ($x, $y).
        $x0 = $x - $cos * $l / 2 + $sin * $taille * 0.36;
        $y0 = $this->hauteur - $y - $sin * $l / 2 - $cos * $taille * 0.36;
        $f = array_search($police, array_keys(self::POLICES), true) + 1;
        $this->flux .= sprintf("BT /F%d %.2F Tf %.2F Tc %s rg %.4F %.4F %.4F %.4F %.2F %.2F Tm (%s) Tj ET\n",
            $f, $taille, $espacement, $this->rvb($couleur), $cos, $sin, -$sin, $cos, $x0, $y0, $this->echapper($texte));
    }

    /**
     * Applique la couleur $couleur à travers un masque : PNG en niveaux de gris 8 bits, non entrelacé, dont chaque
     * pixel est l'opacité de l'encre (0 = transparent). Sert à la signature. Haut de l'image en $y, hauteur $h (la
     * largeur suit les proportions du PNG), $x selon $alignement. Renvoie false si le fichier ne convient pas.
     */
    public function encre(float $x, float $y, float $h, string $fichier, string $couleur, string $alignement = 'gauche'): bool {
        $png = is_file($fichier) ? (string) file_get_contents($fichier) : '';
        if (!str_starts_with($png, "\x89PNG\r\n\x1A\n")) {
            return false;
        }
        $donnees = '';
        $entete = null;
        for ($i = 8; $i + 8 <= strlen($png); $i += 12 + $taille) {
            ['taille' => $taille, 'type' => $type] = unpack('Ntaille/a4type', substr($png, $i, 8));
            if ($type === 'IHDR') {
                $entete = unpack('Nlargeur/Nhauteur/Cbits/Ccouleur/Ccompression/Cfiltre/Centrelace', substr($png, $i + 8, 13));
            } elseif ($type === 'IDAT') {
                $donnees .= substr($png, $i + 8, $taille);
            } elseif ($type === 'IEND') {
                break;
            }
        }
        if (!$entete || $entete['bits'] !== 8 || $entete['couleur'] !== 0 || $entete['entrelace'] !== 0 || $donnees === '') {
            return false;
        }
        $this->images[] = ['largeur' => $entete['largeur'], 'hauteur' => $entete['hauteur'], 'masque' => $donnees,
                           'couleur' => $couleur];
        $l = $h * $entete['largeur'] / $entete['hauteur'];
        $x -= ['gauche' => 0, 'centre' => $l / 2, 'droite' => $l][$alignement];
        $this->flux .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /Im%d Do Q\n", $l, $h, $x, $this->hauteur - $y - $h,
            count($this->images));
        return true;
    }

    /**
     * QR code (matrice de QrCode::matrice) de côté $cote en ($x, $y), sur un fond blanc qui déborde de 4 modules
     * (marge exigée par les lecteurs). Les modules sombres d'une même ligne sont regroupés en un rectangle.
     */
    public function qr(float $x, float $y, float $cote, array $matrice, string $couleur): void {
        $module = $cote / count($matrice);
        $this->rectangle($x - 4 * $module, $y - 4 * $module, $cote + 8 * $module, $cote + 8 * $module, '#FFFFFF');
        $boites = '';
        foreach ($matrice as $ligne => $modules) {
            $modules[] = false;
            $debut = null;
            foreach ($modules as $colonne => $sombre) {
                if ($sombre && $debut === null) {
                    $debut = $colonne;
                } elseif (!$sombre && $debut !== null) {
                    // Léger recouvrement pour qu'aucun filet clair n'apparaisse entre deux lignes à l'impression.
                    $boites .= sprintf('%.3F %.3F %.3F %.3F re ', $x + $debut * $module,
                        $this->hauteur - $y - ($ligne + 1) * $module, ($colonne - $debut) * $module, $module + 0.02);
                    $debut = null;
                }
            }
        }
        $this->flux .= $boites . $this->rvb($couleur) . " rg f\n";
    }

    /** Trace le chemin en cours (extrémités et angles arrondis). */
    public function tracer(string $couleur, float $epaisseur): void {
        $this->flux .= sprintf("1 J 1 j %s RG %.2F w S\n", $this->rvb($couleur), $epaisseur);
    }

    /** Le document PDF complet. */
    public function sortie(string $titre): string {
        $contenu = function_exists('gzcompress') ? gzcompress($this->flux) : $this->flux;
        $filtre = function_exists('gzcompress') ? ' /Filter /FlateDecode' : '';
        $polices = '';
        $objets = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '',
            '<< /Length ' . strlen($contenu) . $filtre . " >>\nstream\n" . $contenu . "\nendstream",
        ];
        foreach (array_values(self::POLICES) as $i => $nom) {
            $polices .= sprintf('/F%d %d 0 R ', $i + 1, count($objets) + 1);
            $objets[] = "<< /Type /Font /Subtype /Type1 /BaseFont /$nom /Encoding /WinAnsiEncoding >>";
        }
        // Chaque image d'encre : une image unie de la couleur, rendue transparente par le masque (SMask) tiré du PNG.
        $images = '';
        foreach ($this->images as $i => $im) {
            $dimensions = sprintf('/Width %d /Height %d /BitsPerComponent 8', $im['largeur'], $im['hauteur']);
            $objets[] = "<< /Type /XObject /Subtype /Image $dimensions /ColorSpace /DeviceGray /Filter /FlateDecode"
                      . sprintf(' /DecodeParms << /Predictor 15 /Colors 1 /BitsPerComponent 8 /Columns %d >>', $im['largeur'])
                      . ' /Length ' . strlen($im['masque']) . " >>\nstream\n" . $im['masque'] . "\nendstream";
            $uni = gzcompress(str_repeat(pack('C3', ...sscanf(ltrim($im['couleur'], '#'), '%02x%02x%02x')),
                $im['largeur'] * $im['hauteur']));
            $objets[] = "<< /Type /XObject /Subtype /Image $dimensions /ColorSpace /DeviceRGB /Filter /FlateDecode"
                      . ' /SMask ' . (count($objets)) . ' 0 R /Length ' . strlen($uni) . " >>\nstream\n" . $uni . "\nendstream";
            $images .= sprintf('/Im%d %d 0 R ', $i + 1, count($objets));
        }
        $objets[2] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << %s>>%s >> /Contents 4 0 R >>',
            $this->largeur, $this->hauteur, $polices, $images !== '' ? " /XObject << $images>>" : '');
        $objets[] = '<< /Title (' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $this->encoder($titre))
                  . ') /Producer (Dukani) /CreationDate (D:' . date('YmdHis') . ') >>';

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $positions = [];
        foreach ($objets as $i => $objet) {
            $positions[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . $objet . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($objets) + 1) . "\n0000000000 65535 f \n";
        foreach ($positions as $p) {
            $pdf .= sprintf("%010d 00000 n \n", $p);
        }
        return $pdf . 'trailer' . "\n<< /Size " . (count($objets) + 1) . ' /Root 1 0 R /Info ' . count($objets)
             . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
    }

    private function encoder(string $texte): string {
        return mb_convert_encoding($texte, 'Windows-1252', 'UTF-8');
    }

    /** Texte encodé et échappé pour une chaîne PDF entre parenthèses. */
    private function echapper(string $texte): string {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $this->encoder($texte));
    }

    private function rvb(string $hex): string {
        [$r, $v, $b] = sscanf(ltrim($hex, '#'), '%02x%02x%02x');
        return sprintf('%.3F %.3F %.3F', $r / 255, $v / 255, $b / 255);
    }
}
