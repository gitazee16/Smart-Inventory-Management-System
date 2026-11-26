<?php
/**
 * Pengaturan aplikasi (admin) — dikelompokkan: identitas, stok, keamanan.
 *
 * @var array<string,array{title:string,items:array<string,array<string,mixed>>}> $groups
 * @var array<string,string> $errors
 * @var string|null $errorMessage
 */
$inputName = static fn (string $key): string => 's_' . str_replace('.', '__', $key);
$error = static fn (string $key): string => (string) ($errors[$key] ?? '');
$timezones = ['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'];
$ranges = [
    'security.session_lifetime'   => [5, 480],
    'security.max_login_attempts' => [3, 20],
    'security.lockout_minutes'    => [1, 60],
];
?>

<?= partial('components/page-header', [
    'title'    => 'Pengaturan',
    'subtitle' => 'Identitas aplikasi, kebijakan stok, dan kebijakan keamanan.',
]) ?>

<?php if (!empty($errorMessage)): ?>
    <div class="mb-4 flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">
        <i data-lucide="alert-triangle" class="mt-0.5 h-4 w-4 shrink-0"></i>
        <span><?= e($errorMessage) ?></span>
    </div>
<?php endif; ?>

<form method="post" action="<?= e(url('/settings')) ?>" class="max-w-3xl space-y-4" novalidate>
    <?= csrf_field() ?>

    <?php foreach ($groups as $group): ?>
        <div class="card p-4">
            <h2 class="mb-4 text-sm font-semibold text-slate-900"><?= e($group['title']) ?></h2>

            <div class="space-y-4">
                <?php foreach ($group['items'] as $key => $item): ?>
                    <?php $name = $inputName((string) $key); ?>
                    <div>
                        <label for="<?= e($name) ?>" class="label"><?= e($item['label']) ?></label>

                        <?php if ($item['type'] === 'bool'): ?>
                            <label class="flex items-start gap-2.5 rounded-lg border border-slate-200 bg-slate-50/60 p-3">
                                <input type="checkbox" id="<?= e($name) ?>" name="<?= e($name) ?>" value="1"
                                       class="mt-0.5 h-4 w-4 rounded border-slate-300"
                                    <?= (string) $item['value'] === '1' ? 'checked' : '' ?>>
                                <span class="text-xs text-slate-600"><?= e($item['help']) ?></span>
                            </label>
                        <?php elseif ($item['type'] === 'int'): ?>
                            <?php [$min, $max] = $ranges[(string) $key] ?? [1, 1000000]; ?>
                            <input type="number" id="<?= e($name) ?>" name="<?= e($name) ?>" class="input <?= $error((string) $key) !== '' ? 'border-rose-400' : '' ?>"
                                   value="<?= e($item['value']) ?>" min="<?= $min ?>" max="<?= $max ?>" step="1" inputmode="numeric">
                        <?php elseif ($key === 'app.timezone'): ?>
                            <select id="<?= e($name) ?>" name="<?= e($name) ?>" class="input">
                                <?php foreach ($timezones as $zone): ?>
                                    <option value="<?= e($zone) ?>" <?= $item['value'] === $zone ? 'selected' : '' ?>><?= e($zone) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <input type="text" id="<?= e($name) ?>" name="<?= e($name) ?>" class="input <?= $error((string) $key) !== '' ? 'border-rose-400' : '' ?>"
                                   value="<?= e($item['value']) ?>" maxlength="120">
                        <?php endif; ?>

                        <?php if ($error((string) $key) !== ''): ?>
                            <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error((string) $key)) ?></p>
                        <?php elseif ($item['type'] !== 'bool'): ?>
                            <p class="help"><?= e($item['help']) ?></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>

    <div class="flex flex-wrap items-center gap-2">
        <button type="submit" class="btn btn-primary">
            <i data-lucide="save" class="h-4 w-4"></i> Simpan Pengaturan
        </button>
        <a href="<?= e(url('/')) ?>" class="btn btn-secondary">Batal</a>
    </div>
</form>

<p class="mt-4 max-w-3xl text-xs text-slate-400">
    Perubahan dicatat di log aktivitas beserta daftar key yang berubah.
    Nilai kebijakan keamanan di sini adalah acuan kebijakan; nilai yang dipakai
    proses login & sesi tetap dibaca dari konfigurasi environment
    (<code class="font-mono">.env</code>) agar tidak berubah di tengah sesi.
</p>
