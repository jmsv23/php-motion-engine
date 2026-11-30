<?php
/** @var \JmFenixDev\MotionComposition\Kit\SceneContext $x */
$text = (string) $x->f('text');
$art = $x->art(420, 1);
$side = $art !== '';
$n = count(preg_split('/\s+/', trim($text)) ?: []);
$size = $x->f('size') ?? ($n <= 3 ? 'xl' : ($n <= 6 ? 'l' : 'm'));
if ($side && $size === 'xl') {
    $size = 'l'; // xl needs the full width
}
?>
<div style="position:absolute;left:<?= $side ? 150 : 140 ?>px;top:0;bottom:0;width:<?= $side ? 1120 : 1640 ?>px;display:flex;flex-direction:column;justify-content:center;text-align:<?= $side ? 'left' : 'center' ?>;align-items:<?= $side ? 'flex-start' : 'center' ?>;transform-origin:<?= $side ? '0% 50%' : '50% 50%' ?>" <?= $x->drift() ?>>
  <?php if ($x->f('kicker') !== null): ?>
  <div class="kicker" style="margin-bottom:28px" <?= $x->a('blur', $x->s + 0.2) ?>><?= $x->e($x->f('kicker')) ?></div>
  <?php endif; ?>
  <h1 class="headline <?= $x->e($size) ?>"><?= $x->words($text, $x->f('em', [])) ?></h1>
</div>
<?php if ($side): ?>
<div style="position:absolute;right:220px;top:330px" <?= $x->a('spin', $x->s + 0.35) ?>>
  <div <?= $x->fx([['at' => $x->s + 1.1, 'dur' => max(0.5, $x->end - $x->s - 1.1), 'from' => ['y' => 0], 'to' => ['y' => -18], 'ease' => 'sine.inOut']]) ?>><?= $art ?></div>
</div>
<?php endif; ?>
