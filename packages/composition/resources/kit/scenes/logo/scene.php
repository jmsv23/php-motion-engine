<?php
/** @var \JmFenixDev\MotionComposition\Kit\SceneContext $x */
$brand = $x->brand();
$logo = $x->f('logo') ?? $brand['logo'];
$t = $x->s + 0.25;
?>
<div class="center layer" style="gap:54px;padding:0 160px">
  <?php if (is_string($logo)): ?>
  <div class="logo-plate" <?= $x->a('zoom', $t) ?>><?= $x->image($logo, null, sprintf('height:%dpx;max-width:1100px', (int) $x->f('logoHeight', 220))) ?></div>
  <?php else: ?>
  <div class="headline xl" style="font-size:170px" <?= $x->a('zoom', $t) ?>><?= $x->e($x->f('name') ?? $brand['name']) ?></div>
  <?php endif; ?>
  <div style="height:8px;width:260px;border-radius:4px;background:var(--accent);transform-origin:center" <?= $x->a('grow', $t + 0.35, ['dur' => 0.6]) ?>></div>
  <?php if ($x->f('text') !== null): ?>
  <div class="headline m" style="font-size:72px;max-width:1500px"><?= $x->words((string) $x->f('text'), $x->f('em', []), $t + 0.5) ?></div>
  <?php endif; ?>
  <?php if ($x->f('chip') !== null): ?>
  <div class="chip" <?= $x->a('rise', $x->cue('chip', 0.6)) ?>><?= $x->e($x->f('chip')) ?></div>
  <?php endif; ?>
</div>
