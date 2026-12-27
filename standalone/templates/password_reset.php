<?php $title = $t->t('passwordReset.pageTitle'); $heading = $t->t('passwordReset.heading'); include __DIR__ . '/partials/header.php'; ?>
<?php if (!empty($error)): ?>
    <p class="error" role="alert"><?= $e($error) ?></p>
<?php endif; ?>
<form method="post" action="<?= $e(url('/password/reset')) ?>">
    <input type="hidden" name="token" value="<?= $e($token ?? '') ?>">
    <label for="password"><?= $e($t->t('passwordReset.newPassword')) ?></label>
    <input type="password" id="password" name="password" required autocomplete="new-password" minlength="8" autofocus>
    <button type="submit"><?= $e($t->t('passwordReset.submit')) ?></button>
</form>
<p class="card__foot"><a href="<?= $e(url('/login')) ?>"><?= $e($t->t('common.backToLogin')) ?></a></p>
<?php include __DIR__ . '/partials/footer.php'; ?>
