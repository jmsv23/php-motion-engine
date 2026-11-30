<?php
/** @var \JmFenixDev\MotionComposition\Kit\SceneContext $x */
$items = $x->f('items', []);
$count = count($items);
$gap = $count > 3 ? 168 : 205;
?>
<?php if ($x->f('title') !== null): ?>
<div style="position:absolute;left:150px;top:140px;width:1620px"><h1 class="headline m" style="font-size:88px"><?= $x->words((string) $x->f('title'), $x->f('em', []), $x->s + 0.2, 0.09) ?></h1></div>
<?php endif; ?>
<div style="position:absolute;left:310px;top:<?= $count > 3 ? 290 : 310 ?>px">
<?php foreach ($items as $i => $item):
    $t = $x->cue('step' . ($i + 1), 0.15 + 0.6 * $i / max(1, $count)); ?>
  <div class="card step" data-at="<?= round($t, 3) ?>" style="position:absolute;left:0;top:<?= $i * $gap ?>px;width:1300px;height:<?= $gap - 34 ?>px;display:flex;align-items:center;gap:34px;padding:0 40px" <?= $x->a('left', $t) ?>>
    <div class="step-n"><?= $i + 1 ?></div>
    <div style="font-family:var(--display);font-weight:var(--wd);font-size:<?= $count > 3 ? 56 : 64 ?>px;flex:1;line-height:1.05"><?= $x->e($item['text']) ?></div>
    <span <?= $x->a('spin', $t + 0.2) ?>><?= $x->badge((string) $item['icon'], $x->tone($i), 104) ?></span>
  </div>
<?php endforeach; ?>
</div>
