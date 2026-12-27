<?php $title = $t->t('logout.pageTitle'); $heading = $t->t('logout.heading'); include __DIR__ . '/partials/header.php'; ?>
<form method="post" action="<?= $e(url('/logout')) ?>">
    <input type="hidden" name="token" value="<?= $e($logoutToken ?? '') ?>">
    <button type="submit"><?= $e($t->t('logout.submit')) ?></button>
</form>
<?php include __DIR__ . '/partials/footer.php'; ?>
