<?php
/**
 * Облегчённые копии фото галереи.
 *
 * Оригиналы лежат в gallery/ и не меняются. Уменьшенные копии в WebP создаются
 * при первом запросе (thumb.php) и хранятся в cache/<размер>/. Имя копии зависит
 * от пути и времени изменения оригинала: заменили фото — копия создастся заново.
 * Папку cache/ можно удалить целиком, она наполнится сама.
 */

// Корень сайта (папка с index.php).
define('SITE_ROOT', dirname(__DIR__));
const GALLERY_DIR = SITE_ROOT . '/gallery';
const GALLERY_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'];

// Длинная сторона копии в пикселях.
const IMAGE_SIZES = [
    'sm' => 800,   // превью в ленте «Все работы» и миниатюры в просмотре
    'md' => 1200,  // сравнение до/после, фото визитки
    'lg' => 1800,  // просмотр фото во весь экран
];
const IMAGE_QUALITY = 80;

/** Есть ли на сервере GD для уменьшения фото. Нет — показываются оригиналы. */
function imageResizeAvailable(): bool
{
    return function_exists('imagecreatetruecolor') && function_exists('imagecreatefromjpeg');
}

function imageCacheExtension(): string
{
    return function_exists('imagewebp') ? 'webp' : 'jpg';
}

function galleryUrl(string $relPath): string
{
    return implode('/', array_map('rawurlencode', array_merge(['gallery'], explode('/', $relPath))));
}

/** Путь копии от корня сайта, например cache/sm/<md5>.webp. */
function imageCachePath(string $relPath, string $size): ?string
{
    $mtime = @filemtime(GALLERY_DIR . '/' . $relPath);
    if ($mtime === false || !isset(IMAGE_SIZES[$size])) return null;
    return 'cache/' . $size . '/' . md5($relPath . '|' . $mtime) . '.' . imageCacheExtension();
}

/**
 * URL фото нужного размера: готовая копия из кэша (отдаётся сервером напрямую)
 * или thumb.php, который создаст её при первом обращении.
 */
function imageUrl(string $relPath, string $size): string
{
    if (!imageResizeAvailable()) return galleryUrl($relPath);
    $cached = imageCachePath($relPath, $size);
    if ($cached === null) return galleryUrl($relPath);
    if (is_file(SITE_ROOT . '/' . $cached)) return $cached;
    return 'thumb.php?' . http_build_query(['s' => $size, 'f' => $relPath, 'v' => basename($cached, '.' . imageCacheExtension())]);
}

/** Ориентация из EXIF у JPEG (1–8). Фото с телефона часто хранятся «лёжа» с пометкой о повороте. */
function jpegOrientation(string $file): int
{
    $handle = @fopen($file, 'rb');
    if (!$handle) return 1;
    $data = (string)fread($handle, 262144);
    fclose($handle);

    $length = strlen($data);
    $read = static function (string $format, int $offset, int $size) use ($data, $length): ?int {
        return $offset >= 0 && $offset + $size <= $length ? unpack($format, substr($data, $offset, $size))[1] : null;
    };
    if (substr($data, 0, 2) !== "\xFF\xD8") return 1;

    $pos = 2;
    while ($pos + 4 <= $length && $data[$pos] === "\xFF") {
        $marker = ord($data[$pos + 1]);
        $segmentLength = $read('n', $pos + 2, 2);
        if ($marker === 0xDA || $segmentLength === null) break; // дальше идут сами пиксели

        if ($marker === 0xE1 && substr($data, $pos + 4, 6) === "Exif\0\0") {
            $tiff = $pos + 10;
            $little = substr($data, $tiff, 2) === 'II';
            $u16 = $little ? 'v' : 'n';
            $u32 = $little ? 'V' : 'N';
            $ifdOffset = $read($u32, $tiff + 4, 4);
            if ($ifdOffset === null) break;
            $ifd = $tiff + $ifdOffset;
            $count = (int)$read($u16, $ifd, 2);
            for ($i = 0; $i < $count; $i++) {
                $entry = $ifd + 2 + $i * 12;
                $tag = $read($u16, $entry, 2);
                if ($tag === null) break;
                if ($tag === 0x0112) {
                    $value = (int)$read($u16, $entry + 8, 2);
                    return $value >= 1 && $value <= 8 ? $value : 1;
                }
            }
            break;
        }
        $pos += 2 + $segmentLength;
    }
    return 1;
}

/** Размер фото так, как его покажет браузер (с учётом поворота по EXIF). */
function imageDisplaySize(string $file): array
{
    $info = @getimagesize($file);
    if (!$info) return [0, 0];
    [$width, $height] = $info;
    if ($info[2] === IMAGETYPE_JPEG && jpegOrientation($file) >= 5) {
        [$width, $height] = [$height, $width];
    }
    return [(int)$width, (int)$height];
}

/** Уменьшает фото до заданной длинной стороны и сохраняет копию. */
function createResizedImage(string $source, string $target, int $maxSide): bool
{
    $info = @getimagesize($source);
    if (!$info) return false;
    [$width, $height, $type] = $info;

    @ini_set('memory_limit', '512M');
    @set_time_limit(60);
    $image = match ($type) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($source),
        IMAGETYPE_PNG  => @imagecreatefrompng($source),
        IMAGETYPE_GIF  => @imagecreatefromgif($source),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($source) : false,
        IMAGETYPE_AVIF => function_exists('imagecreatefromavif') ? @imagecreatefromavif($source) : false,
        default        => false,
    };
    if (!$image) return false;

    $scale = min(1, $maxSide / max($width, $height));
    $newWidth = max(1, (int)round($width * $scale));
    $newHeight = max(1, (int)round($height * $scale));

    $resized = imagecreatetruecolor($newWidth, $newHeight);
    // Прозрачные места (PNG) заливаем белым.
    imagefill($resized, 0, 0, imagecolorallocate($resized, 255, 255, 255));
    imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
    imagedestroy($image);

    $orientation = $type === IMAGETYPE_JPEG ? jpegOrientation($source) : 1;
    if (in_array($orientation, [5, 6], true)) $resized = imagerotate($resized, -90, 0);
    if (in_array($orientation, [7, 8], true)) $resized = imagerotate($resized, 90, 0);
    if ($orientation === 3) $resized = imagerotate($resized, 180, 0);
    if (in_array($orientation, [2, 5, 7], true)) imageflip($resized, IMG_FLIP_HORIZONTAL);
    if ($orientation === 4) imageflip($resized, IMG_FLIP_VERTICAL);

    $directory = dirname($target);
    if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) return false;

    // Пишем во временный файл и переименовываем, чтобы никто не получил недописанную копию.
    $temp = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (imageCacheExtension() === 'webp') {
        $saved = imagewebp($resized, $temp, IMAGE_QUALITY);
    } else {
        imageinterlace($resized, true);
        $saved = imagejpeg($resized, $temp, IMAGE_QUALITY);
    }
    imagedestroy($resized);

    if (!$saved || !@rename($temp, $target)) {
        @unlink($temp);
        return is_file($target);
    }
    return true;
}
