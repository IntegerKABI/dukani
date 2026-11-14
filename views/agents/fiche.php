<?php
/**
 * Fiche d'un agent. Variables : $agent (avec « compte » : nom du compte de connexion lié), $soldes ([devise => du,
 * avances_imputees, paye, reste, avances_libres, net]), $avances (avec periode, caisse, auteur), $pieces_avances
 * ([avance_id => piece_id]), $remunerations, $decaissements (mouvements de caisse de l'agent), $pieces (justificatifs de
 * l'agent), $caisses (actives, vides sans agents.gerer), $periode_proposee (string).
 */
$peut_gerer = peut('agents.gerer');
$saisie = ancienne_saisie() ?? [];
$action_saisie = (string) ($saisie['action'] ?? '');
$ancien_de = fn(string $action, string $champ, string $defaut = '') => e($action_saisie === $action && !is_array($saisie[$champ] ?? '') ? ($saisie[$champ] ?? $defaut) : $defaut);
$convenue = (float) $agent['remuneration_convenue'] > 0 ? number_format((float) $agent['remuneration_convenue'], 2, ',', '') : '';
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('agents')) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Agents</a>
        <h1><?= e($agent['nom']) ?><?php if (!$agent['actif']): ?> <?= etiquette('Désactivé', 'neutre') ?><?php endif; ?></h1>
        <p class="page-sous-titre"><?= e($agent['fonction'] !== '' ? $agent['fonction'] : 'Agent') ?><?= $agent['telephone'] !== '' ? ' · ' . e(telephone_affiche($agent['telephone'])) : '' ?></p>
    </div>
    <div class="page-actions">
        <?php if ($peut_gerer && $agent['actif']): ?>
        <button type="button" class="bouton" data-ouvrir="#remuneration"><?= icone('plus', 18) ?> Rémunération</button>
        <?php if ($caisses): ?><button type="button" class="bouton bouton-secondaire" data-ouvrir="#avance"><?= icone('argent', 18) ?> Avance</button><?php endif; ?>
        <?php endif; ?>
        <?php if ($peut_gerer): ?>
        <a href="<?= e(url('agent-modifier', ['id' => $agent['id']])) ?>" class="bouton bouton-contour"><?= icone('modifier', 18) ?> Modifier</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($soldes): ?>
<div class="tuiles">
    <?php foreach ($soldes as $devise => $s): ?>
    <div class="tuile<?= $s['reste'] > 0.004 ? ' tuile-alerte' : '' ?>">
        <span class="tuile-libelle">Solde restant à payer (<?= e($devise) ?>)</span>
        <span class="tuile-valeur"><?= argent($s['reste'], $devise) ?></span>
        <span class="tuile-detail">dû <?= argent($s['du'], $devise) ?> − avances <?= argent($s['avances_imputees'], $devise) ?> − payé <?= argent($s['paye'], $devise) ?></span>
    </div>
    <div class="tuile">
        <span class="tuile-libelle">Avances non imputées (<?= e($devise) ?>)</span>
        <span class="tuile-valeur"><?= argent($s['avances_libres'], $devise) ?></span>
        <span class="tuile-detail"><?= $s['avances_libres'] > 0.004 ? 'déjà sorties de la caisse, à déduire d\'une rémunération' : 'aucune avance en attente' ?></span>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="colonnes">
    <div class="pile">
        <div class="section-titre sans-marge"><h2>Rémunérations par période</h2></div>
        <?php if (!$remunerations): ?>
            <?php partiel('_vide', ['vide_titre' => 'Aucune rémunération constatée', 'vide_texte' => 'Constatez la rémunération d\'une période : les avances déjà versées en seront déduites.', 'vide_icone' => 'agents']); ?>
        <?php else: ?>
        <div class="tableau-cadre">
            <table class="tableau">
                <thead><tr><th>Période</th><th>Statut</th><th class="num">Total dû</th><th class="num">Avances déduites</th><th class="num">Payé</th><th class="num">Reste</th></tr></thead>
                <tbody>
                    <?php foreach ($remunerations as $r): $reste = Remuneration::reste($r); ?>
                    <tr>
                        <td class="principal"><a href="<?= e(url('remuneration', ['id' => $r['id']])) ?>"><?= e($r['periode']) ?></a></td>
                        <td data-libelle="Statut"><?= etiquette_statut('charge', $r['statut']) ?></td>
                        <td data-libelle="Total dû" class="num gras"><?= argent($r['total_du'], $r['devise']) ?></td>
                        <td data-libelle="Avances déduites" class="num"><?= argent($r['avances_deduites'], $r['devise']) ?></td>
                        <td data-libelle="Payé" class="num"><?= argent($r['montant_paye'], $r['devise']) ?></td>
                        <td data-libelle="Reste" class="num<?= $reste > 0.004 ? ' texte-danger gras' : '' ?>"><?= argent($reste, $r['devise']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <div class="section-titre"><h2>Avances</h2></div>
        <?php if (!$avances): ?>
            <p class="discret">Aucune avance versée à cet agent.</p>
        <?php else: ?>
        <div class="tableau-cadre">
            <table class="tableau">
                <thead><tr><th>Date</th><th>Motif</th><th class="num">Montant</th><th>Sortie de</th><th>Imputation</th></tr></thead>
                <tbody>
                    <?php foreach ($avances as $av): ?>
                    <tr>
                        <td class="principal"><?= e(date_courte($av['date_avance'])) ?></td>
                        <td data-libelle="Motif"><?= e($av['motif'] !== '' ? $av['motif'] : '—') ?>
                            <?php if (isset($pieces_avances[$av['id']])): ?>
                            <small><a href="<?= e(Depot::url((int) $pieces_avances[$av['id']])) ?>" target="_blank" rel="noopener" data-sans-chargement><?= icone('piece', 16) ?> Justificatif</a></small>
                            <?php endif; ?></td>
                        <td data-libelle="Montant" class="num gras"><?= argent($av['montant'], $av['devise']) ?></td>
                        <td data-libelle="Sortie de"><?= e($av['caisse'] ?? '—') ?><?php if ($av['auteur']): ?><small><?= e($av['auteur']) ?></small><?php endif; ?></td>
                        <td data-libelle="Imputation">
                            <?php if ($av['remuneration_id']): ?>
                            <a href="<?= e(url('remuneration', ['id' => $av['remuneration_id']])) ?>"><?= etiquette('Déduite de ' . $av['periode'], 'succes') ?></a>
                            <?php else: ?><?= etiquette('À déduire', 'alerte') ?><?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <div class="section-titre"><h2>Historique des décaissements</h2></div>
        <?php if (!$decaissements): ?>
            <p class="discret">Rien n'est encore sorti de la caisse pour cet agent.</p>
        <?php else: ?>
        <div class="carte carte-sans-marge">
            <ul class="liste-lignes">
                <?php foreach ($decaissements as $m): ?>
                <li>
                    <span class="ligne-texte">
                        <strong><?= e(Tresorerie::NATURES[$m['nature']] ?? $m['nature']) ?></strong>
                        <span><?= e(date_heure($m['date_operation'])) ?> · <?= e($m['caisse']) ?><?= $m['auteur'] ? ' · ' . e($m['auteur']) : '' ?></span>
                    </span>
                    <span class="ligne-valeur"><?= argent($m['montant'], $m['devise']) ?><span><?= e($m['motif']) ?></span></span>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <p class="liste-resume espace-haut">Chaque ligne est une sortie de caisse, et une seule : une avance déduite d'une rémunération n'en crée pas d'autre.</p>
        <?php endif; ?>
    </div>

    <div class="pile">
        <div class="carte">
            <div class="carte-tete"><h3>Identité</h3></div>
            <dl class="fiche">
                <div><dt>Nom</dt><dd><?= e($agent['nom']) ?></dd></div>
                <div><dt>Téléphone</dt><dd><?= $agent['telephone'] !== '' ? tel($agent['telephone']) : '—' ?></dd></div>
                <div><dt>Fonction</dt><dd><?= e($agent['fonction'] !== '' ? $agent['fonction'] : '—') ?></dd></div>
                <div><dt>Rémunération convenue</dt><dd><?= (float) $agent['remuneration_convenue'] > 0 ? argent($agent['remuneration_convenue'], $agent['devise']) : '—' ?></dd></div>
                <div><dt>Périodicité</dt><dd><?= e(Agent::PERIODICITES[$agent['periodicite']] ?? $agent['periodicite']) ?></dd></div>
                <div><dt>Compte de connexion</dt><dd><?= e($agent['compte'] ?? 'Aucun') ?></dd></div>
                <div><dt>Enregistré le</dt><dd><?= e(date_courte($agent['cree_le'])) ?></dd></div>
            </dl>
            <?php if ($peut_gerer): ?>
            <div class="carte-pied">
                <form method="post" action="<?= e(url('agent-action')) ?>"<?= $agent['actif'] ? ' data-confirmer="Désactiver ' . e($agent['nom']) . ' ? Son historique est conservé, mais il ne recevra plus d\'avance et ne sera plus proposé comme acheteur." data-confirmer-libelle="Désactiver"' : '' ?>>
                    <?= csrf_champ() ?>
                    <input type="hidden" name="agent_id" value="<?= (int) $agent['id'] ?>">
                    <input type="hidden" name="action" value="<?= $agent['actif'] ? 'desactiver' : 'activer' ?>">
                    <button class="<?= $agent['actif'] ? 'lien lien-danger' : 'lien' ?>"><?= $agent['actif'] ? 'Désactiver cet agent' : 'Réactiver cet agent' ?></button>
                </form>
            </div>
            <?php endif; ?>
        </div>

        <div class="carte">
            <div class="carte-tete"><h3>Justificatifs</h3></div>
            <?php $pieces_vide = 'Aucun document joint (contrat, pièce d\'identité, reçu signé…).'; require dirname(__DIR__) . '/caisse/_justificatifs.php'; ?>
            <?php if ($peut_gerer): ?>
            <form method="post" action="<?= e(url('agent-action')) ?>" enctype="multipart/form-data" class="espace-haut">
                <?= csrf_champ() ?>
                <input type="hidden" name="action" value="joindre">
                <input type="hidden" name="objet" value="agent">
                <input type="hidden" name="objet_id" value="<?= (int) $agent['id'] ?>">
                <label class="depot">
                    <input type="file" name="justificatif" accept="image/*,application/pdf" data-apercu data-taille-max="<?= (int) config('depot_taille_max') ?>" required>
                    <span class="depot-icone"><?= icone('piece', 24) ?></span>
                    <span class="depot-texte"><strong>Joindre un document</strong><span data-depot-nom>Photo ou PDF</span></span>
                    <img class="depot-apercu pousse" alt="Aperçu du document choisi" hidden>
                </label>
                <div class="form-actions"><button class="bouton bouton-petit bouton-contour" data-en-ligne>Ajouter le document</button></div>
            </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($peut_gerer && $agent['actif'] && $caisses): ?>
<dialog class="modale" id="avance" aria-labelledby="avance-titre"<?= $action_saisie === 'avance' ? ' data-ouverte' : '' ?>>
    <form method="post" action="<?= e(url('agent-action')) ?>" enctype="multipart/form-data">
        <?= csrf_champ() ?><?= jeton_champ() ?>
        <input type="hidden" name="action" value="avance">
        <input type="hidden" name="agent_id" value="<?= (int) $agent['id'] ?>">
        <div class="modale-tete">
            <h2 id="avance-titre">Avance à <?= e($agent['nom']) ?></h2>
            <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
        </div>
        <div class="modale-corps pile">
            <p class="discret sans-marge">L'argent sort de la caisse maintenant, une seule fois. L'avance sera déduite de la prochaine rémunération dans la même devise.</p>
            <div class="champ">
                <label for="avance-montant">Montant <span class="requis" aria-hidden="true">*</span></label>
                <div class="champ-monnaie">
                    <input type="text" id="avance-montant" name="montant" inputmode="decimal" value="<?= $ancien_de('avance', 'montant') ?>" required>
                    <select class="devise" name="devise" aria-label="Devise de l'avance">
                        <?php foreach (array_keys(DEVISES) as $devise): ?>
                        <option<?= $ancien_de('avance', 'devise', $agent['devise']) === $devise ? ' selected' : '' ?>><?= e($devise) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="champ">
                <label for="avance-caisse">Caisse ou compte</label>
                <select id="avance-caisse" name="caisse_id" required>
                    <?php foreach ($caisses as $c): ?>
                    <option value="<?= (int) $c['id'] ?>"<?= ($action_saisie === 'avance' ? $ancien_de('avance', 'caisse_id') === (string) $c['id'] : $c['devise'] === $agent['devise'] && !isset($caisse_avance)) ? ' selected' : '' ?>><?= e($c['nom']) ?> — <?= argent($c['solde'], $c['devise']) ?></option>
                    <?php if ($c['devise'] === $agent['devise']) { $caisse_avance = true; } ?>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="champs">
                <div class="champ">
                    <label for="avance-date">Date</label>
                    <input type="date" id="avance-date" name="date" value="<?= $ancien_de('avance', 'date', date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>">
                </div>
                <div class="champ">
                    <label for="avance-taux">Taux (francs pour 1 dollar)</label>
                    <input type="text" id="avance-taux" name="taux" inputmode="decimal" value="<?= $ancien_de('avance', 'taux', (string) (float) taux_du_jour()) ?>" aria-describedby="avance-taux-aide">
                </div>
            </div>
            <p class="aide sans-marge" id="avance-taux-aide">Le taux ne sert que si la caisse est dans une autre devise que l'avance.</p>
            <div class="champ">
                <label for="avance-motif">Motif <span class="facultatif">(facultatif)</span></label>
                <input type="text" id="avance-motif" name="motif" maxlength="200" value="<?= $ancien_de('avance', 'motif') ?>" placeholder="Avance sur rémunération">
            </div>
            <label class="depot">
                <input type="file" name="justificatif" accept="image/*,application/pdf" data-apercu data-taille-max="<?= (int) config('depot_taille_max') ?>">
                <span class="depot-icone"><?= icone('piece', 24) ?></span>
                <span class="depot-texte"><strong>Reçu signé <span class="facultatif">(facultatif)</span></strong><span data-depot-nom>Photo ou PDF</span></span>
                <img class="depot-apercu pousse" alt="Aperçu du reçu choisi" hidden>
            </label>
        </div>
        <div class="modale-pied">
            <button type="button" class="bouton bouton-contour" data-fermer>Annuler</button>
            <button class="bouton" data-en-ligne>Remettre l'avance</button>
        </div>
    </form>
</dialog>
<?php endif; ?>

<?php if ($peut_gerer && $agent['actif']): ?>
<dialog class="modale modale-large" id="remuneration" aria-labelledby="remuneration-titre"<?= $action_saisie === 'remuneration' ? ' data-ouverte' : '' ?>>
    <form method="post" action="<?= e(url('agent-action')) ?>" data-remuneration>
        <?= csrf_champ() ?><?= jeton_champ() ?>
        <input type="hidden" name="action" value="remuneration">
        <input type="hidden" name="agent_id" value="<?= (int) $agent['id'] ?>">
        <div class="modale-tete">
            <h2 id="remuneration-titre">Rémunération d'une période</h2>
            <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
        </div>
        <div class="modale-corps pile">
            <div class="champs">
                <div class="champ">
                    <label for="rem-periode">Période <span class="requis" aria-hidden="true">*</span></label>
                    <input type="text" id="rem-periode" name="periode" maxlength="20" value="<?= $ancien_de('remuneration', 'periode', $periode_proposee) ?>" required aria-describedby="rem-periode-aide">
                    <p class="aide" id="rem-periode-aide">Un mois s'écrit AAAA-MM. Une seule rémunération par période.</p>
                </div>
                <div class="champ">
                    <label for="rem-devise">Devise</label>
                    <select id="rem-devise" name="devise" data-remuneration-devise>
                        <?php foreach (array_keys(DEVISES) as $devise): ?>
                        <option<?= $ancien_de('remuneration', 'devise', $agent['devise']) === $devise ? ' selected' : '' ?>><?= e($devise) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="champ">
                    <label for="rem-base">Base</label>
                    <input type="text" id="rem-base" name="base" inputmode="decimal" value="<?= $ancien_de('remuneration', 'base', $convenue) ?>" data-remuneration-plus>
                </div>
                <div class="champ">
                    <label for="rem-primes">Primes</label>
                    <input type="text" id="rem-primes" name="primes" inputmode="decimal" value="<?= $ancien_de('remuneration', 'primes') ?>" data-remuneration-plus>
                </div>
                <div class="champ">
                    <label for="rem-commissions">Commissions</label>
                    <input type="text" id="rem-commissions" name="commissions" inputmode="decimal" value="<?= $ancien_de('remuneration', 'commissions') ?>" data-remuneration-plus>
                </div>
                <div class="champ">
                    <label for="rem-retenues">Retenues</label>
                    <input type="text" id="rem-retenues" name="retenues" inputmode="decimal" value="<?= $ancien_de('remuneration', 'retenues') ?>" data-remuneration-moins>
                </div>
                <div class="champ champ-large">
                    <label for="rem-notes">Notes <span class="facultatif">(facultatif)</span></label>
                    <input type="text" id="rem-notes" name="notes" maxlength="500" value="<?= $ancien_de('remuneration', 'notes') ?>">
                </div>
            </div>
            <input type="hidden" name="taux" value="<?= e((string) (float) taux_du_jour()) ?>">
            <dl class="totaux">
                <div class="totaux-total"><dt>Total dû</dt><dd data-remuneration-total>—</dd></div>
            </dl>
            <?php if ($soldes): ?>
            <div class="note note-info"><?= icone('info') ?><div class="note-corps">
                <p>Avances déjà versées et non encore déduites :
                    <?= implode(' · ', array_map(fn($devise, $s) => argent($s['avances_libres'], $devise), array_keys($soldes), $soldes)) ?>.
                    Celles de la devise choisie seront déduites du total dû, sans nouvelle sortie de caisse.</p>
            </div></div>
            <?php endif; ?>
        </div>
        <div class="modale-pied">
            <button type="button" class="bouton bouton-contour" data-fermer>Annuler</button>
            <button class="bouton" data-en-ligne>Constater la rémunération</button>
        </div>
    </form>
</dialog>
<?php endif; ?>
