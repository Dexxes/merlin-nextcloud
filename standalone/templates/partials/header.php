<?php
/**
 * Rahmen der Seiten ohne die Web-App (Anmeldung, Registrierung, Passwort,
 * Login Flow, Abmelde-Rückfrage): Karte mit Logo und Überschrift, darunter
 * Sprachwahl (partials/footer.php).
 *
 * @var \Merlin\Standalone\I18n\Translator $t
 * @var string $title Seitentitel
 * @var string $heading Überschrift in der Karte
 * @var string|null $tagline Unterzeile
 */
$e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
if (!function_exists('url')) {
    function url(string $path): string {
        $basePath = \Merlin\Standalone\Http\Response::getBasePath();
        return str_starts_with($path, '/') ? $basePath . $path : $path;
    }
}
?>
<!DOCTYPE html>
<html lang="<?= $e($t->locale()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $e($title ?? 'Merlin') ?></title>
<link rel="icon" href="<?= $e(url('/img/favicon.svg')) ?>">
<link rel="stylesheet" href="<?= $e(url('/css/merlin.css')) ?>">
</head>
<body class="auth">
<main class="card">
<img class="logo" src="<?= $e(url('/img/icon-512.png')) ?>" alt="" width="132" height="132">
<h1><?= $e($heading) ?></h1>
<?php if (!empty($tagline)): ?>
<p class="tagline"><?= $e($tagline) ?></p>
<?php endif; ?>
