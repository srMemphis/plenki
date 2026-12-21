<?php
/**
 * Главная страница: собирает разделы из gallery/ и выводит шаблон templates/page.php.
 */
require __DIR__ . '/app/config.php';
require __DIR__ . '/app/images.php';
require __DIR__ . '/app/gallery.php';

$galleryRoot = GALLERY_DIR;
$allowedExtensions = GALLERY_EXTENSIONS;

$filmCategories = discoverCategories($galleryRoot);
foreach ($filmCategories as $index => $category) {
    $filmCategories[$index] = loadCategory($category, $galleryRoot, $allowedExtensions, (int)$comparePairsLimit);
}

$phoneTel = preg_replace('/[^0-9+]/', '', (string)($siteConfig['phoneHref'] ?? ''));
$maxUrl = (string)($siteConfig['maxUrl'] ?? '');
if (!preg_match('~^https?://~i', $maxUrl)) {
    $maxUrl = '';
}
// Фото визитки: gallery/Визитка.jpg (подойдёт любое поддерживаемое расширение). Нет файла — заглушка.
$heroPhotoUrl = '';
foreach (scandir($galleryRoot) ?: [] as $filename) {
    if (!is_file($galleryRoot . '/' . $filename)) continue;
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $stem = pathinfo($filename, PATHINFO_FILENAME);
    if (in_array($stem, ['Визитка', 'визитка', 'ВИЗИТКА'], true) && in_array($extension, $allowedExtensions, true)) {
        $heroPhotoUrl = imageUrl($filename, 'md');
        break;
    }
}

require __DIR__ . '/templates/page.php';
