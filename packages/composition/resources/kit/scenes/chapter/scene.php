<?php
/** @var \JmFenixDev\MotionComposition\Kit\SceneContext $x */
$t = $x->s;
$n = $x->f('n');
$art = $x->art(320, 'white');
$top = $n !== null ? 640 : 380;
?>
<div style="position:absolute;left:-300px;top:-300px;width:2520px;height:1680px;transform:rotate(-8deg);z-index:5">
  <div style="position:absolute;inset:0;background:var(--ink)" <?= $x->fx([['at' => $t + 0.05, 'dur' => 0.6, 'from' => ['x' => 0], 'to' => ['x' => 2600], 'ease' => 'power3.in']]) ?>></div>
  <div style="position:absolute;inset:0;background:var(--mark)" <?= $x->fx([['at' => $t + 0.18, 'dur' => 0.6, 'from' => ['x' => 0], 'to' => ['x' => 2600], 'ease' => 'power3.in']]) ?>></div>
</div>
<?php if ($n !== null): ?>
<div style="position:absolute;left:120px;top:150px;font-family:var(--display);font-weight:var(--wd);font-size:520px;line-height:.8;letter-spacing:-.06em;color:transparent;-webkit-text-stroke:10px var(--fg)" <?= $x->a('slam', $t + 0.45) ?>><?= $x->e($n) ?></div>
<?php endif; ?>
<div style="position:absolute;left:150px;top:<?= $top ?>px;width:<?= $art !== '' ? 1300 : 1650 ?>px" data-fit="<?= 1080 - $top - 80 ?>">
  <?php if ($x->f('kicker') !== null): ?>
  <div class="kicker" style="margin-bottom:18px" <?= $x->a('blur', $t + 0.6) ?>><?= $x->e($x->f('kicker')) ?></div>
  <?php endif; ?>
  <h1 class="headline l"><?= $x->words((string) $x->f('title'), $x->f('em', []), $t + 0.7) ?></h1>
</div>
<?php if ($art !== ''): ?>
<div style="position:absolute;right:170px;top:<?= $n !== null ? 170 : 330 ?>px" <?= $x->a('spin', $t + 0.75) ?>><?= $art ?></div>
<?php endif; ?>
