<?php
require __DIR__ . '/config.php';
require __DIR__ . '/images.php';

$galleryRoot = GALLERY_DIR;
$allowedExtensions = GALLERY_EXTENSIONS;
// Папка с парами до/после для главного блока (принимаются оба варианта названия).
const DEMO_FOLDERS = ['Демонстративные образцы', 'Демонстрационные образцы'];
// Необязательный файл с описанием вида плёнки внутри его папки.
const DESCRIPTION_FILE = 'Описание.txt';

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function urlPath(array $parts): string
{
    return implode('/', array_map('rawurlencode', $parts));
}

function plural(int $n, string $one, string $few, string $many): string
{
    $n10 = $n % 10;
    $n100 = $n % 100;
    if ($n10 === 1 && $n100 !== 11) return $one;
    if ($n10 >= 2 && $n10 <= 4 && ($n100 < 12 || $n100 > 14)) return $few;
    return $many;
}

/** Фото одной папки, отсортированные по номеру в начале имени. */
function loadPhotos(array $pathParts, string $galleryRoot, array $allowedExtensions): array
{
    $directory = $galleryRoot . '/' . implode('/', $pathParts);
    if (!is_dir($directory)) {
        return [];
    }

    $photos = [];
    foreach (scandir($directory) ?: [] as $filename) {
        if (!is_file($directory . '/' . $filename)) continue;
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!in_array($extension, $allowedExtensions, true)) continue;

        $size = imageDisplaySize($directory . '/' . $filename);
        $relPath = implode('/', array_merge($pathParts, [$filename]));
        $stem = pathinfo($filename, PATHINFO_FILENAME);
        // «1 Бронза зеркальная до» → «Бронза зеркальная до»
        $caption = trim(preg_replace('/^\s*\d+[\s.\-_)]*/u', '', $stem));
        $photos[] = [
            'filename' => $filename,
            'url'      => urlPath(array_merge(['gallery'], $pathParts, [$filename])), // оригинал
            'thumb'    => imageUrl($relPath, 'sm'),
            'medium'   => imageUrl($relPath, 'md'),
            'view'     => imageUrl($relPath, 'lg'),
            'caption'  => $caption !== '' ? $caption : 'Выполненная работа',
            'width'    => (int)$size[0],
            'height'   => (int)$size[1],
            'isBefore' => (bool)preg_match('/(?<!\p{L})до(?!\p{L})/iu', $stem),
            'isAfter'  => (bool)preg_match('/(?<!\p{L})после(?!\p{L})/iu', $stem),
        ];
    }

    usort($photos, static fn(array $a, array $b): int => strnatcasecmp($a['filename'], $b['filename']));
    return $photos;
}

/** Каждое фото «до» связывается со следующим за ним фото «после». */
function findPairs(array $photos): array
{
    $pairs = [];
    $before = null;
    foreach ($photos as $photo) {
        if ($photo['isBefore']) {
            $before = $photo;
        } elseif ($photo['isAfter'] && $before !== null) {
            $pairs[] = ['before' => $before, 'after' => $photo];
            $before = null;
        }
    }
    return $pairs;
}

/** «3 Бронза зеркальная» → «Бронза зеркальная»: номер в начале задаёт только порядок. */
function displayName(string $folderName): string
{
    $name = trim(preg_replace('/^\s*\d+[\s.\-_)]*/u', '', $folderName));
    return $name !== '' ? $name : $folderName;
}

/** Якорь для ссылки на раздел латиницей: «Бронза зеркальная» → «bronza-zerkalnaya». */
function slugify(string $text): string
{
    static $map = [
        'а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'e','ж'=>'zh','з'=>'z','и'=>'i','й'=>'y',
        'к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f',
        'х'=>'h','ц'=>'ts','ч'=>'ch','ш'=>'sh','щ'=>'sch','ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya',
        'А'=>'a','Б'=>'b','В'=>'v','Г'=>'g','Д'=>'d','Е'=>'e','Ё'=>'e','Ж'=>'zh','З'=>'z','И'=>'i','Й'=>'y',
        'К'=>'k','Л'=>'l','М'=>'m','Н'=>'n','О'=>'o','П'=>'p','Р'=>'r','С'=>'s','Т'=>'t','У'=>'u','Ф'=>'f',
        'Х'=>'h','Ц'=>'ts','Ч'=>'ch','Ш'=>'sh','Щ'=>'sch','Ъ'=>'','Ы'=>'y','Ь'=>'','Э'=>'e','Ю'=>'yu','Я'=>'ya',
    ];
    $slug = strtolower(strtr($text, $map));
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', $slug), '-');
    return $slug !== '' ? $slug : 'film';
}

/**
 * Текст из файла «Описание.txt» в папке вида плёнки или объекта (необязательный).
 * Переносы строк, абзацы и табуляция (отступы) сохраняются.
 */
function readDescription(string $directory): string
{
    $file = $directory . '/' . DESCRIPTION_FILE;
    if (!is_file($file)) return '';
    $text = (string)file_get_contents($file);
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);                 // BOM
    if (!preg_match('//u', $text) && function_exists('iconv')) {        // сохранён не в UTF-8 (Блокнот, ANSI)
        $text = (string)@iconv('Windows-1251', 'UTF-8//IGNORE', $text);
    }
    // Пробелы в конце строк не нужны; табуляция и отступы в начале остаются.
    $lines = array_map('rtrim', preg_split('/\R/u', $text));
    return trim(preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines)), "\n");
}

/**
 * Описание в HTML: пустая строка в файле — новый абзац, перенос строки сохраняется,
 * **текст в двойных звёздочках** — жирным.
 */
function descriptionHtml(string $text): string
{
    $paragraphs = preg_split('/\n{2,}/', $text);
    // Табуляцию показывает CSS (white-space: pre-wrap), поэтому переносы — только через <br> без «\n».
    return implode('', array_map(static function ($p) {
        $html = preg_replace('/\*\*(.+?)\*\*/su', '<strong>$1</strong>', e($p));
        return '<p>' . str_replace("\n", '<br>', $html) . '</p>';
    }, $paragraphs));
}

/**
 * Виды плёнки = папки внутри gallery/. Порядок — по номеру в начале имени папки,
 * название на сайте — имя папки без номера. Новая папка — новый раздел.
 */
function discoverCategories(string $galleryRoot): array
{
    $folders = array_filter(scandir($galleryRoot) ?: [], static fn($name) =>
        $name[0] !== '.' && is_dir($galleryRoot . '/' . $name)
    );
    usort($folders, 'strnatcasecmp');

    $categories = [];
    $usedIds = [];
    foreach ($folders as $folder) {
        $name = displayName($folder);
        $id = $baseId = slugify($name);
        for ($i = 2; isset($usedIds[$id]); $i++) $id = $baseId . '-' . $i;
        $usedIds[$id] = true;
        $categories[] = [
            'id'          => $id,
            'name'        => $name,
            'folder'      => $folder,
            'description' => readDescription($galleryRoot . '/' . $folder),
        ];
    }
    return $categories;
}

function loadCategory(array $category, string $galleryRoot, array $allowedExtensions, int $pairsLimit): array
{
    $folder = $category['folder'];
    $objects = [];
    $directory = $galleryRoot . '/' . $folder;

    $subfolders = is_dir($directory) ? array_filter(scandir($directory) ?: [], static fn($name) =>
        $name !== '.' && $name !== '..' && !in_array($name, DEMO_FOLDERS, true) && is_dir($directory . '/' . $name)
    ) : [];
    natcasesort($subfolders);

    foreach ($subfolders as $subfolder) {
        $photos = loadPhotos([$folder, $subfolder], $galleryRoot, $allowedExtensions);
        if ($photos) {
            $objects[] = [
                'label'       => displayName($subfolder),
                'photos'      => $photos,
                'description' => readDescription($directory . '/' . $subfolder),
            ];
        }
    }

    // Пары до/после — только из папки «Демонстративные образцы».
    $pairs = [];
    $hasDemo = false;
    foreach (DEMO_FOLDERS as $demoFolder) {
        $hasDemo = $hasDemo || is_dir($directory . '/' . $demoFolder);
        $pairs = array_merge($pairs, findPairs(loadPhotos([$folder, $demoFolder], $galleryRoot, $allowedExtensions)));
    }

    // Нет папки «Демонстративные образцы» — нет и заглушек до/после (раздел только с текстом).
    $category['hasDemo'] = $hasDemo;
    $category['objects'] = $objects;
    $category['pairs'] = array_slice($pairs, 0, $pairsLimit);
    $category['count'] = array_sum(array_map(static fn($o) => count($o['photos']), $objects));
    return $category;
}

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
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#17212b">
    <meta name="description" content="Поклейка плёнки на окна: серебро, бронза, зеркальная, чёрная, матовая плёнка и односторонняя видимость. Фото работ до и после.">
    <title><?= e($siteConfig['businessName']) ?> — поклейка плёнки на окна</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<a class="skip-link" href="#content">Перейти к содержимому</a>

<header class="site-header" id="top">
    <div class="container header-inner">
        <a class="brand" href="#top" aria-label="На главную">
            <span class="brand-mark" aria-hidden="true"><span></span><span></span><span></span></span>
            <span class="brand-copy">
                <strong><?= e($siteConfig['businessName']) ?></strong>
                <small><?= e($siteConfig['tagline']) ?></small>
            </span>
        </a>
        <div class="header-contacts">
            <a class="call-button" href="tel:<?= e($phoneTel) ?>" aria-label="Позвонить: <?= e($siteConfig['phoneDisplay']) ?>">
                <svg class="call-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.46.57 3.6a1 1 0 0 1-.25 1z"/></svg>
                <span class="call-label"><?= e($siteConfig['phoneDisplay']) ?></span>
            </a>
            <?php if ($maxUrl !== ''): ?>
                <a class="max-button" href="<?= e($maxUrl) ?>" target="_blank" rel="noopener noreferrer">
                    <img class="max-symbol" src="assets/max-logo.jpg" alt="" width="20" height="20"> <span class="max-label">Написать в MAX</span>
                </a>
            <?php endif; ?>
        </div>
    </div>
</header>

<nav class="gallery-nav" aria-label="Виды плёнки">
    <div class="container gallery-nav-inner">
        <?php foreach ($filmCategories as $category): ?>
            <a href="#<?= e($category['id']) ?>" class="nav-link"><?= e($category['name']) ?></a>
        <?php endforeach; ?>
    </div>
</nav>

<main id="content">
    <section class="hero">
        <div class="container hero-layout">
            <div class="hero-copy">
                <h1>Безопасность<br>Внешний вид<br><em>Больше комфорта<br>Больше приватности</em></h1>
            </div>
            <p class="hero-description">Тонировка, матирование, бронирование плёнками остекления архитектурных объектов (не автомобили)</p>
            <div class="hero-photo">
                <?php if ($heroPhotoUrl !== ''): ?>
                    <img src="<?= e($heroPhotoUrl) ?>" alt="Окно после поклейки плёнки">
                <?php else: ?>
                    <div class="hero-photo-placeholder">ФОТО</div>
                <?php endif; ?>
            </div>
            <!-- Кнопка внизу визитки: на ПК — под текстом на уровне низа фото, на телефоне — под фото -->
            <div class="hero-actions">
                <a class="primary-button" href="#works">Фотографии наших реальных объектов <span aria-hidden="true">↓</span></a>
            </div>
        </div>
    </section>

    <section class="catalog-section" id="works">
        <div class="container">
            <div class="section-heading">
                <h2>Галерея выполненных работ</h2>
            </div>

            <?php foreach ($filmCategories as $category): ?>
                <section class="film-block" id="<?= e($category['id']) ?>">
                    <header class="film-heading">
                        <div class="film-title">
                            <h3><?= e($category['name']) ?></h3>
                            <?php if ($category['description'] !== ''): ?><?= descriptionHtml($category['description']) ?><?php endif; ?>
                        </div>
                        <?php if ($category['count'] > 0): ?>
                            <span class="film-count"><?= (int)$category['count'] ?> фото</span>
                        <?php endif; ?>
                    </header>

                    <?php if ($category['pairs'] || $category['hasDemo'] || $category['objects']): ?>
                    <div class="film-body">
                        <?php if ($category['pairs']): ?>
                            <div class="compare-row">
                                <?php foreach ($category['pairs'] as $pair): ?>
                                    <figure class="compare" data-compare>
                                        <img class="compare-img compare-before" src="<?= e($pair['before']['medium']) ?>" alt="<?= e($category['name'] . ': до') ?>" loading="lazy" draggable="false">
                                        <img class="compare-img compare-after" src="<?= e($pair['after']['medium']) ?>" alt="<?= e($category['name'] . ': после') ?>" loading="lazy" draggable="false">
                                        <svg class="compare-line" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                                            <line x1="100" y1="0" x2="0" y2="100" vector-effect="non-scaling-stroke"/>
                                        </svg>
                                        <span class="compare-tag compare-tag-before">До</span>
                                        <span class="compare-tag compare-tag-after">После</span>
                                        <button class="compare-handle" type="button" role="slider" aria-label="Разделитель до/после" aria-valuemin="0" aria-valuemax="100" aria-valuenow="50">
                                            <span aria-hidden="true">⤡</span>
                                        </button>
                                    </figure>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif ($category['hasDemo']): ?>
                            <!-- Заглушка: папка «Демонстративные образцы» есть, но пар до/после в ней пока нет -->
                            <div class="compare-row" title="Добавьте пары до/после в gallery/<?= e($category['folder']) ?>/<?= e(DEMO_FOLDERS[0]) ?>/">
                                <?php for ($i = 0; $i < (int)$comparePairsLimit; $i++): ?>
                                    <figure class="compare compare-placeholder" data-compare>
                                        <div class="compare-img compare-before"><span>Фото до</span></div>
                                        <div class="compare-img compare-after"><span>Фото после</span></div>
                                        <svg class="compare-line" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                                            <line x1="100" y1="0" x2="0" y2="100" vector-effect="non-scaling-stroke"/>
                                        </svg>
                                        <span class="compare-tag compare-tag-before">До</span>
                                        <span class="compare-tag compare-tag-after">После</span>
                                        <button class="compare-handle" type="button" role="slider" aria-label="Разделитель до/после" aria-valuemin="0" aria-valuemax="100" aria-valuenow="50">
                                            <span aria-hidden="true">⤡</span>
                                        </button>
                                    </figure>
                                <?php endfor; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($category['objects']): ?>
                            <div class="film-more" id="<?= e($category['id']) ?>-more" hidden>
                                <?php foreach ($category['objects'] as $object): ?>
                                    <div class="object">
                                        <div class="object-heading">
                                            <span class="object-marker" aria-hidden="true"></span>
                                            <h4><?= e($object['label']) ?></h4>
                                            <span class="object-rule"></span>
                                            <small><?= count($object['photos']) ?> <?= plural(count($object['photos']), 'фото', 'фото', 'фото') ?></small>
                                        </div>
                                        <div class="object-strip-wrap">
                                            <button class="strip-arrow strip-prev" type="button" aria-label="Прокрутить влево">‹</button>
                                            <div class="object-strip">
                                                <?php foreach ($object['photos'] as $photo): ?>
                                                    <a class="strip-photo" href="<?= e($photo['url']) ?>" data-view="<?= e($photo['view']) ?>" data-width="<?= (int)$photo['width'] ?>" target="_blank" rel="noopener" title="<?= e($photo['caption']) ?>">
                                                        <img src="<?= e($photo['thumb']) ?>" alt="<?= e($category['name'] . ': ' . $photo['caption']) ?>" loading="lazy"<?php if ($photo['width'] && $photo['height']): ?> width="<?= $photo['width'] ?>" height="<?= $photo['height'] ?>"<?php endif; ?>>
                                                        <span class="strip-caption"><?= e($photo['caption']) ?></span>
                                                    </a>
                                                <?php endforeach; ?>
                                            </div>
                                            <button class="strip-arrow strip-next" type="button" aria-label="Прокрутить вправо">›</button>
                                        </div>
                                        <?php if ($object['description'] !== ''): ?>
                                            <div class="object-description"><?= descriptionHtml($object['description']) ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <button class="more-toggle" type="button" aria-expanded="false" aria-controls="<?= e($category['id']) ?>-more"
                                    data-label-open="Все работы (<?= (int)$category['count'] ?>)" data-label-close="Свернуть">
                                <span class="more-label">Все работы (<?= (int)$category['count'] ?>)</span>
                                <svg class="more-icon" viewBox="0 0 512 512" aria-hidden="true">
                                    <rect x="16" y="16" width="480" height="480" rx="80"/>
                                    <polyline points="112,176 256,320 400,176"/>
                                </svg>
                            </button>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
    </section>

</main>

<!-- Тонкая полоса с контактами: появляется, когда шапка ушла за экран -->
<footer class="site-footer">
    <div class="container footer-inner">
        <div class="footer-contacts">
            <a class="call-button footer-call" href="tel:<?= e($phoneTel) ?>" aria-label="Позвонить: <?= e($siteConfig['phoneDisplay']) ?>">
                <svg class="call-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.46.57 3.6a1 1 0 0 1-.25 1z"/></svg>
                <span class="call-label"><?= e($siteConfig['phoneDisplay']) ?></span>
            </a>
            <?php if ($maxUrl !== ''): ?>
                <a class="max-button footer-max" href="<?= e($maxUrl) ?>" target="_blank" rel="noopener noreferrer">
                    <img class="max-symbol" src="assets/max-logo.jpg" alt="" width="20" height="20"> <span class="max-label">Написать в MAX</span>
                </a>
            <?php endif; ?>
        </div>
        <button class="footer-top" type="button" aria-label="Вернуться в начало страницы" title="Наверх">
            <span aria-hidden="true">↑</span>
        </button>
    </div>
</footer>
<script src="assets/app.js" defer></script>
<script src="assets/lightbox.js" defer></script>
</body>
</html>
