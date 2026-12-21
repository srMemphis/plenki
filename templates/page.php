<?php /* Разметка страницы. Данные готовит index.php. */ ?>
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
                                            <svg class="compare-handle-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h16M8.5 7.5L4 12l4.5 4.5M15.5 7.5L20 12l-4.5 4.5"/></svg>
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
                                            <svg class="compare-handle-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h16M8.5 7.5L4 12l4.5 4.5M15.5 7.5L20 12l-4.5 4.5"/></svg>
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
                                            <button class="strip-arrow strip-prev" type="button" aria-label="Прокрутить влево"><svg class="strip-arrow-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button>
                                            <div class="object-strip">
                                                <?php foreach ($object['photos'] as $photo): ?>
                                                    <a class="strip-photo" href="<?= e($photo['url']) ?>" data-view="<?= e($photo['view']) ?>" data-width="<?= (int)$photo['width'] ?>" target="_blank" rel="noopener" title="<?= e($photo['caption']) ?>">
                                                        <img src="<?= e($photo['thumb']) ?>" alt="<?= e($category['name'] . ': ' . $photo['caption']) ?>" loading="lazy"<?php if ($photo['width'] && $photo['height']): ?> width="<?= $photo['width'] ?>" height="<?= $photo['height'] ?>"<?php endif; ?>>
                                                        <span class="strip-caption"><?= e($photo['caption']) ?></span>
                                                    </a>
                                                <?php endforeach; ?>
                                            </div>
                                            <button class="strip-arrow strip-next" type="button" aria-label="Прокрутить вправо"><svg class="strip-arrow-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></button>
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
