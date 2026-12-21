<?php
/**
 * Отдаёт уменьшенную копию фото из gallery/, при первом обращении создаёт её в cache/.
 * thumb.php?s=sm|md|lg&f=<путь внутри gallery>
 * Если уменьшить не удалось (нет GD, битый файл) — перенаправляет на оригинал.
 */
require __DIR__ . '/app/images.php';

function notFound(): never
{
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Not found');
}

$size = (string)($_GET['s'] ?? '');
$relPath = trim(str_replace('\\', '/', (string)($_GET['f'] ?? '')), '/');
if (!isset(IMAGE_SIZES[$size]) || $relPath === '') notFound();

// Только файлы внутри gallery/ с разрешённым расширением.
$galleryReal = realpath(GALLERY_DIR);
$sourceReal = realpath(GALLERY_DIR . '/' . $relPath);
$extension = strtolower(pathinfo($relPath, PATHINFO_EXTENSION));
if ($galleryReal === false || $sourceReal === false || !is_file($sourceReal)
    || !str_starts_with($sourceReal, $galleryReal . DIRECTORY_SEPARATOR)
    || !in_array($extension, GALLERY_EXTENSIONS, true)) {
    notFound();
}

$cachePath = imageCachePath($relPath, $size);
$target = $cachePath !== null ? __DIR__ . '/' . $cachePath : null;

if ($target === null || !imageResizeAvailable()
    || (!is_file($target) && !createResizedImage($sourceReal, $target, IMAGE_SIZES[$size]))) {
    header('Location: ' . galleryUrl($relPath), true, 302);
    exit;
}

header('Content-Type: ' . (imageCacheExtension() === 'webp' ? 'image/webp' : 'image/jpeg'));
header('Content-Length: ' . filesize($target));
// В адресе есть версия файла (параметр v), поэтому копию можно хранить в браузере долго.
header('Cache-Control: public, max-age=31536000, immutable');
readfile($target);
