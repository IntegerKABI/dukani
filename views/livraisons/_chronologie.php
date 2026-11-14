<?php
/**
 * Chronologie des statuts horodatés d'une livraison.
 * Variables attendues : $evenements (Livraison::evenements()), $livraison (pour le statut en cours).
 */
$chrono_terminee = in_array($livraison['statut'], ['livree', 'retour'], true);
$chrono_suite = ['a_preparer' => ['prete', 'en_cours', 'livree'], 'prete' => ['en_cours', 'livree'], 'en_cours' => ['livree']][$livraison['statut']] ?? [];
$chrono_dernier = count($evenements) - 1;
?>
<ol class="chronologie">
    <?php foreach ($evenements as $chrono_i => $evenement): ?>
    <?php $chrono_classe = $evenement['statut'] === 'echec' ? 'echec' : ($chrono_i === $chrono_dernier && !$chrono_terminee ? 'actuel' : 'fait'); ?>
    <li class="<?= $chrono_classe ?>">
        <span class="chronologie-titre"><?= e(Livraison::libelleEvenement($evenement['statut'])) ?></span>
        <time datetime="<?= e(date('Y-m-d\TH:i', strtotime($evenement['cree_le']))) ?>"><?= e(date_heure($evenement['cree_le'])) ?></time>
        <?php if ($evenement['note'] !== '' || $evenement['auteur']): ?>
        <p><?= e($evenement['note']) ?><?php if ($evenement['auteur']): ?> <span class="discret">Par <?= e($evenement['auteur']) ?>.</span><?php endif; ?></p>
        <?php endif; ?>
    </li>
    <?php endforeach; ?>
    <?php foreach ($chrono_suite as $chrono_statut): ?>
    <li class="a-venir"><span class="chronologie-titre"><?= e(Livraison::libelleEvenement($chrono_statut)) ?></span><span class="chronologie-detail">À venir</span></li>
    <?php endforeach; ?>
</ol>
