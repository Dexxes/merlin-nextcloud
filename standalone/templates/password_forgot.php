<?php $title = $t->t('passwordForgot.pageTitle'); $heading = $t->t('passwordForgot.heading'); include __DIR__ . '/partials/header.php'; ?>
<?php if (!empty($message)): ?>
    <p class="success" role="status"><?= $e($message) ?></p>
<?php elseif (isset($mailAvailable) && !$mailAvailable): ?>
    <p class="muted"><?= $e($t->t('passwordForgot.noMail')) ?></p>
<?php else: ?>
<form method="post" action="<?= $e(url('/password/forgot')) ?>">
    <label for="email"><?= $e($t->t('common.email')) ?></label>
    <input type="email" id="email" name="email" required autocomplete="email" autofocus>
    <button type="submit"><?= $e($t->t('passwordForgot.submit')) ?></button>
</form>
<?php endif; ?>
<p class="card__foot"><a href="<?= $e(url('/login')) ?>"><?= $e($t->t('common.backToLogin')) ?></a></p>
<?php include __DIR__ . '/partials/footer.php'; ?>
