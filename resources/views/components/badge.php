<?php
/**
 * Badge status. Nada: success | warning | danger | neutral | info.
 *
 * @var string $label
 * @var string $tone
 */
$tone = $tone ?? 'neutral';
$tones = [
    'success' => 'badge-success',
    'warning' => 'badge-warning',
    'danger'  => 'badge-danger',
    'neutral' => 'badge-neutral',
    'info'    => 'badge-info',
];
?>
<span class="badge <?= $tones[$tone] ?? $tones['neutral'] ?>"><?= e($label) ?></span>
