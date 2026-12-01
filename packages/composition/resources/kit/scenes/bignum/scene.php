<?php
/** @var \JmFenixDev\MotionComposition\Kit\SceneContext $x */
$value = $x->f('value');
$numeric = is_int($value) || is_float($value);
$t = $x->cue('value', 0.2);
// The label comes first; the number enters just before the voice says it, so
// a late cue doesn't leave a zero on screen for seconds.
$enter = max($x->s + 0.3, $t - 0.4);
$prefix = (string) $x->f('prefix', '');
$suffix = (string) $x->f('suffix', '');
$dec = (int) $x->f('dec', 0);
$from = (float) $x->f('from', 0);
$len = mb_strlen($prefix . ($numeric ? number_format((float) $value, $dec) : (string) $x->f('text', '')) . $suffix);
$size = $len <= 4 ? 430 : ($len <= 6 ? 330 : 250);
?>
<div class="center layer" style="padding:0 120px 40px" <?= $x->drift(1.05) ?>>
  <?php if ($numeric): ?>
  <div style="font-family:var(--display);font-weight:var(--wd);font-size:<?= $size ?>px;line-height:.9;letter-spacing:-.05em;color:var(--fg);font-variant-numeric:tabular-nums" <?= $x->a('zoom', $enter) ?> <?= $x->count(['at' => $t, 'dur' => 1.2, 'from' => $from, 'to' => $value, 'dec' => $dec, 'prefix' => $prefix, 'suffix' => $suffix]) ?>><?= $x->e($prefix . number_format($from, $dec) . $suffix) ?></div>
  <?php else: ?>
  <div style="font-family:var(--display);font-weight:var(--wd);font-size:<?= $size ?>px;line-height:.9;letter-spacing:-.05em;color:var(--fg)" <?= $x->a('slam', $t) ?>><?= $x->e($prefix . $x->f('text', '') . $suffix) ?></div>
  <?php endif; ?>
  <?php if ($x->f('label') !== null): ?>
  <div class="headline m" style="font-size:76px;max-width:1500px;margin-top:28px"><?= $x->words((string) $x->f('label'), [], $x->s + 0.45, 0.08) ?></div>
  <?php endif; ?>
  <?php if ($x->f('sub') !== null): ?>
  <div class="chip" style="margin-top:56px" <?= $x->a('pop', $x->cue('sub', 0.7)) ?>><?= $x->e($x->f('sub')) ?></div>
  <?php endif; ?>
</div>
