<?php $title = $t->t('register.pageTitle'); $heading = $t->t('register.heading'); include __DIR__ . '/partials/header.php'; ?>
<?php if (!empty($error)): ?>
    <p class="error" role="alert"><?= $e($error) ?></p>
<?php endif; ?>
<?php if (!empty($message)): ?>
    <p class="success" role="status"><?= $e($message) ?></p>
<?php elseif (empty($confirmFailed)): ?>
<form method="post" action="<?= $e(url('/register')) ?>">
    <label for="username"><?= $e($t->t('common.username')) ?></label>
    <input type="text" id="username" name="username" required autocomplete="username" autofocus>
    <label for="email"><?= $e($t->t('common.email')) ?></label>
    <input type="email" id="email" name="email" required autocomplete="email">
    <label for="password"><?= $e($t->t('common.password')) ?></label>
    <input type="password" id="password" name="password" required autocomplete="new-password" minlength="8">
    <?php if (!empty($inviteRequired)): ?>
    <label for="invite_password"><?= $e($t->t('register.invitePassword')) ?></label>
    <input type="password" id="invite_password" name="invite_password" required autocomplete="off">
    <?php endif; ?>
    <button type="submit"><?= $e($t->t('register.submit')) ?></button>
</form>
<?php endif; ?>
<p class="card__foot"><a href="<?= $e(url('/login')) ?>"><?= $e($t->t('common.backToLogin')) ?></a></p>
<?php include __DIR__ . '/partials/footer.php'; ?>
