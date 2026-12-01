<?php
/**
 * Shared Public Header
 * Heritage Cottage Hotel
 * 
 * Preserves the exact visual identity, Google Fonts, styling, and navigation.
 * 
 * Variables accepted:
 * - $pageTitle (string): Custom title for <title> tag.
 * - $activePage (string): 'home', 'rooms', 'about', 'gallery', 'contact', 'book'.
 * - $extraStyles (array): Additional CSS filenames to load (e.g. ['rooms.css']).
 */

$siteTitle = 'Heritage Cottage Hotel';
$fullTitle = !empty($pageTitle) ? $pageTitle . ' — ' . $siteTitle : $siteTitle;
$activePage = $activePage ?? '';
$extraStyles = $extraStyles ?? [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($fullTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="theme-color" content="#f5f2ea">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600&family=Playfair+Display:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="styles.css?v=2">
    <?php foreach ($extraStyles as $cssFile): ?>
        <link rel="stylesheet" href="<?= htmlspecialchars($cssFile, ENT_QUOTES, 'UTF-8') ?>">
    <?php endforeach; ?>
    <script src="animations.js?v=2" defer></script>
</head>
<body>
    <header>
        <div class="container">
            <h1 data-animation="animate--fade-in">Heritage Cottage Hotel</h1>
            <nav id="primary-navigation" aria-label="Primary" data-animation="animate--fade-up">
                <ul>
                    <li><a href="index.html#home" <?= $activePage === 'home' ? 'aria-current="page"' : '' ?>>Home</a></li>
                    <li><a href="rooms.php" <?= $activePage === 'rooms' ? 'aria-current="page"' : '' ?>>Rooms</a></li>
                    <li><a href="about.html" <?= $activePage === 'about' ? 'aria-current="page"' : '' ?>>About</a></li>
                    <li><a href="gallery.html" <?= $activePage === 'gallery' ? 'aria-current="page"' : '' ?>>Gallery</a></li>
                    <li><a href="contact.html" <?= $activePage === 'contact' ? 'aria-current="page"' : '' ?>>Contact</a></li>
                </ul>
            </nav>
            <button class="nav-toggle" type="button" aria-label="Open navigation menu" aria-controls="primary-navigation" aria-expanded="false">
                <span></span>
                <span></span>
                <span></span>
            </button>
        </div>
    </header>

    <!-- Toast notification container (populated by JS) -->
    <div class="toast-container" aria-live="polite" aria-atomic="true"></div>
