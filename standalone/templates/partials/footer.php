</main>
<footer class="lang-switch">
    <?php foreach (['de' => 'Deutsch', 'en' => 'English'] as $code => $name): ?>
    <a href="<?= $e(url('/lang/' . $code . '?return=' . rawurlencode($requestPath))) ?>"<?= $t->locale() === $code ? ' class="lang-switch__active"' : '' ?>><?= $name ?></a>
    <?php endforeach; ?>
    <a href="https://github.com/dexxes/merlin-nextcloud" target="_blank" rel="noopener noreferrer"><?= $e($t->t('common.sourceCode')) ?></a>
</footer>
<script>
// Auge im Passwortfeld: ohne JavaScript gibt es den Knopf nicht.
document.querySelectorAll('input[type="password"]').forEach((input) => {
    const box = document.createElement('span');
    box.className = 'password';
    input.replaceWith(box);
    const eye = document.createElement('button');
    eye.type = 'button';
    eye.className = 'password__eye';
    eye.setAttribute('aria-label', <?= json_encode($t->t('common.showPassword'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>);
    eye.setAttribute('aria-pressed', 'false');
    eye.addEventListener('click', () => {
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        eye.setAttribute('aria-pressed', String(show));
    });
    box.append(input, eye);
    if (input.hasAttribute('autofocus')) input.focus();
});
</script>
</body>
</html>
