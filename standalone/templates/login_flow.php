<?php
$title = $t->t('login.pageTitle');
$heading = $t->t(match ($state ?? 'form') { 'invalid' => 'loginFlow.invalidHeading', 'done' => 'loginFlow.doneHeading', default => 'loginFlow.heading' });
include __DIR__ . '/partials/header.php';
?>
<?php if (($state ?? 'form') === 'invalid'): ?>
    <p class="error"><?= $e($t->t('loginFlow.invalidBody')) ?></p>
<?php elseif ($state === 'done'): ?>
    <p class="success"><?= $e($t->t('loginFlow.doneBody')) ?></p>
<?php else: ?>
    <p class="muted"><?= $e($t->t('loginFlow.hint')) ?></p>
    <p><?= $e($t->t('loginFlow.client')) ?> <strong><?= $e((string) (($clientName ?? '') !== '' ? $clientName : $t->t('loginFlow.unknownClient'))) ?></strong></p>
    <?php if (($startedFrom ?? '') !== ''): ?>
        <p class="muted"><?= $e($t->t('loginFlow.started', ['address' => $startedFrom, 'minutes' => $startedMinutes])) ?><br>
        <?= $e($t->t('loginFlow.yourAddress', ['address' => $yourAddress])) ?></p>
    <?php endif; ?>
    <p class="warning"><?= $e($t->t('loginFlow.warning')) ?></p>
    <?php if (!empty($error)): ?>
        <p class="error" role="alert"><?= $e($error) ?></p>
    <?php endif; ?>
    <form method="post" action="<?= $e(url('/login/v2/flow/' . rawurlencode($flowToken))) ?>">
    <label for="username"><?= $e($t->t('common.username')) ?></label>
    <input type="text" id="username" name="username" required autocomplete="username" autofocus>
    <label for="password"><?= $e($t->t('common.password')) ?></label>
    <input type="password" id="password" name="password" required autocomplete="current-password">
        <button type="submit"><?= $e($t->t('loginFlow.submit')) ?></button>
    </form>
<?php endif; ?>
<?php include __DIR__ . '/partials/footer.php'; ?>
