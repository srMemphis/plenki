<?php
/**
 * Разделы сайта из папок gallery/: виды плёнки, объекты, пары до/после, описания.
 */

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
