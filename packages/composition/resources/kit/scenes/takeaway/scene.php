<?php
/** @var \JmFenixDev\MotionComposition\Kit\SceneContext $x */
$label = $x->f('label') ?? $x->label('takeaway', 'Key takeaway');
$art = $x->art(360, 3);
?>
<div style="position:absolute;left:150px;top:0;bottom:0;width:<?= $art !== '' ? 1250 : 1620 ?>px;display:flex;flex-direction:column;justify-content:center">
  <?php if ($x->f('showLabel', true)): ?>
  <div class="chip" style="align-self:flex-start;margin-bottom:46px;background:var(--mark);color:var(--mark-fg)" <?= $x->a('left', $x->s + 0.2) ?>><?= $x->icon('pin', 48) ?><?= $x->e($label) ?></div>
  <?php endif; ?>
  <h1 class="headline m"><?= $x->words((string) $x->f('text'), $x->f('em', []), $x->s + 0.45) ?></h1>
  <div style="height:16px;width:420px;margin-top:48px;border-radius:8px;background:var(--accent);transform-origin:left center" <?= $x->a('grow', $x->cue('line', 0.75), ['dur' => 0.8]) ?>></div>
</div>
<?php if ($art !== ''): ?>
<div style="position:absolute;right:170px;top:360px" <?= $x->a('spin', $x->s + 0.6) ?>><?= $art ?></div>
<?php endif; ?>
