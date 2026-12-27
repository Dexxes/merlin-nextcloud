<?php $title = $t->t('login.pageTitle'); $heading = 'Merlin'; $tagline = $t->t('login.tagline'); include __DIR__ . '/partials/header.php'; ?>
<?php if (!empty($error)): ?>
    <p class="error" role="alert"><?= $e($error) ?></p>
<?php endif; ?>
<form method="post" action="<?= $e(url('/login')) ?>">
    <?php if (($return ?? '/') !== '/'): ?>
        <input type="hidden" name="return" value="<?= $e($return) ?>">
    <?php endif; ?>
    <label for="username"><?= $e($t->t('common.username')) ?></label>
    <input type="text" id="username" name="username" autocomplete="username" required autofocus>

    <div class="label-row">
        <label for="password"><?= $e($t->t('common.password')) ?></label>
        <a href="<?= $e(url('/password/forgot')) ?>"><?= $e($t->t('login.forgotPassword')) ?></a>
    </div>
    <input type="password" id="password" name="password" autocomplete="current-password" required>

    <button type="submit"><?= $e($t->t('login.submit')) ?></button>
</form>
<?php if (!empty($allowSelfRegistration)): ?>
    <p class="card__foot"><?= $e($t->t('login.noAccount')) ?> <a href="<?= $e(url('/register')) ?>"><?= $e($t->t('login.createAccount')) ?></a></p>
<?php endif; ?>
<?php include __DIR__ . '/partials/footer.php'; ?>
