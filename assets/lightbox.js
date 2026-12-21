/*
 * Просмотр фото во весь экран.
 * Открывается по клику на фото в блоке «Все работы» и показывает все фото этого вида плёнки.
 * Листание: стрелки на экране и клавиатуре, колесо мыши, свайп, миниатюры.
 * Клик по фото — увеличение (к точке клика), перетаскивание — перемещение, повторный клик — назад.
 */
(() => {
    const SLIDE_DELAY = 3000;
    const icon = (body) => `<svg viewBox="0 0 24 24" aria-hidden="true">${body}</svg>`;
    const ICONS = {
        zoom: icon('<circle cx="10.5" cy="10.5" r="6.5"/><path d="M20 20l-4.8-4.8"/>'),
        play: icon('<path class="icon-play" d="M8 5.5v13l10-6.5z"/><path class="icon-pause" d="M8.5 5.5v13M15.5 5.5v13"/>'),
        full: icon('<path d="M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5"/>'),
        thumbs: icon('<path d="M5 5h.01M12 5h.01M19 5h.01M5 12h.01M12 12h.01M19 12h.01M5 19h.01M12 19h.01M19 19h.01" stroke-width="3.2"/>'),
        close: icon('<path d="M6 6l12 12M18 6L6 18"/>'),
        prev: icon('<path d="M15 5l-7 7 7 7"/>'),
        next: icon('<path d="M9 5l7 7-7 7"/>'),
    };

    const root = document.createElement('div');
    root.className = 'lb';
    root.hidden = true;
    root.setAttribute('role', 'dialog');
    root.setAttribute('aria-modal', 'true');
    root.setAttribute('aria-label', 'Просмотр фотографий');
    root.innerHTML = `
        <div class="lb-bg"></div>
        <div class="lb-progress"></div>
        <div class="lb-top">
            <span class="lb-counter" aria-live="polite"></span>
            <div class="lb-tools">
                <button class="lb-btn" type="button" data-act="zoom" title="Увеличить" aria-label="Увеличить">${ICONS.zoom}</button>
                <button class="lb-btn" type="button" data-act="play" title="Слайдшоу" aria-label="Слайдшоу">${ICONS.play}</button>
                <button class="lb-btn" type="button" data-act="full" title="Во весь экран" aria-label="Во весь экран">${ICONS.full}</button>
                <button class="lb-btn" type="button" data-act="thumbs" title="Миниатюры" aria-label="Миниатюры" aria-pressed="true">${ICONS.thumbs}</button>
                <button class="lb-btn" type="button" data-act="close" title="Закрыть (Esc)" aria-label="Закрыть">${ICONS.close}</button>
            </div>
        </div>
        <div class="lb-stage">
            <img class="lb-img" alt="" draggable="false">
            <span class="lb-spinner" aria-hidden="true"></span>
        </div>
        <button class="lb-btn lb-nav lb-prev" type="button" data-act="prev" title="Предыдущее" aria-label="Предыдущее фото">${ICONS.prev}</button>
        <button class="lb-btn lb-nav lb-next" type="button" data-act="next" title="Следующее" aria-label="Следующее фото">${ICONS.next}</button>
        <div class="lb-caption"></div>
        <div class="lb-thumbs"></div>`;
    document.body.appendChild(root);

    const $ = (selector) => root.querySelector(selector);
    const bg = $('.lb-bg');
    const stage = $('.lb-stage');
    const img = $('.lb-img');
    const counter = $('.lb-counter');
    const caption = $('.lb-caption');
    const thumbs = $('.lb-thumbs');
    if (window.scrollFade) window.scrollFade(thumbs);
    const progress = $('.lb-progress');

    let items = [];
    let index = 0;
    let lastFocus = null;
    let playTimer = null;
    const view = { scale: 1, x: 0, y: 0 };

    /* ---------- Открытие и закрытие ---------- */
    function open(list, start) {
        items = list;
        lastFocus = document.activeElement;
        thumbs.innerHTML = items.map((item, i) =>
            `<button class="lb-thumb" type="button" data-index="${i}" aria-label="Фото ${i + 1}"><img src="${item.thumb}" alt="" loading="lazy"></button>`
        ).join('');

        const scrollbar = window.innerWidth - document.documentElement.clientWidth;
        document.documentElement.style.overflow = 'hidden';
        document.body.style.paddingRight = scrollbar ? scrollbar + 'px' : '';

        root.hidden = false;
        requestAnimationFrame(() => root.classList.add('is-open'));
        show(start);
        $('[data-act="close"]').focus({ preventScroll: true });
    }

    function close() {
        stopSlideshow();
        if (document.fullscreenElement) document.exitFullscreen().catch(() => {});
        root.classList.remove('is-open');
        root.hidden = true;
        img.removeAttribute('src');
        document.documentElement.style.overflow = '';
        document.body.style.paddingRight = '';
        if (lastFocus) lastFocus.focus({ preventScroll: true });
    }

    /* ---------- Показ фото ---------- */
    function show(i) {
        index = (i + items.length) % items.length;
        const item = items[index];
        resetZoom(false);

        root.classList.add('is-loading');
        img.classList.add('is-loading');
        img.alt = item.caption;
        img.onload = () => {
            if (img.getAttribute('src') !== item.src) return;
            root.classList.remove('is-loading');
            img.classList.remove('is-loading');
        };
        img.src = item.src;
        bg.style.backgroundImage = `url("${item.thumb}")`;

        counter.textContent = `${index + 1} / ${items.length}`;
        caption.innerHTML = '';
        if (item.group) caption.append(Object.assign(document.createElement('b'), { textContent: item.group }), ' · ');
        caption.append(item.caption);

        thumbs.querySelectorAll('.lb-thumb').forEach((thumb, n) => thumb.classList.toggle('is-active', n === index));
        const active = thumbs.children[index];
        if (active) thumbs.scrollLeft = active.offsetLeft - (thumbs.clientWidth - active.offsetWidth) / 2;

        [index + 1, index - 1].forEach((n) => { new Image().src = items[(n + items.length) % items.length].src; });
        if (playTimer) restartProgress();
    }

    const next = () => show(index + 1);
    const prev = () => show(index - 1);

    /* ---------- Увеличение и перемещение ---------- */
    function applyView(animate = true) {
        root.classList.toggle('is-panning', !animate);
        img.style.transform = `translate(${view.x}px, ${view.y}px) scale(${view.scale})`;
        root.classList.toggle('is-zoomed', view.scale > 1);
    }

    function clampView() {
        const maxX = Math.max(0, (img.offsetWidth * view.scale - stage.clientWidth) / 2);
        const maxY = Math.max(0, (img.offsetHeight * view.scale - stage.clientHeight) / 2);
        view.x = Math.min(maxX, Math.max(-maxX, view.x));
        view.y = Math.min(maxY, Math.max(-maxY, view.y));
    }

    function zoomAt(clientX, clientY) {
        if (!img.naturalWidth) return;
        const rect = img.getBoundingClientRect();
        const dx = clientX - (rect.left + rect.width / 2);
        const dy = clientY - (rect.top + rect.height / 2);
        // Увеличиваем до реального размера оригинала, но не меньше чем в 2 и не больше чем в 4 раза.
        const item = items[index];
        view.scale = Math.min(4, Math.max(2, (item.fullWidth || img.naturalWidth) / img.offsetWidth));
        view.x = -dx * (view.scale - 1);
        view.y = -dy * (view.scale - 1);
        clampView();
        applyView();
        loadOriginal(item);
    }

    // Обычно показывается облегчённая копия; оригинал скачивается, только когда фото увеличивают,
    // и подменяет копию, как только загрузится.
    function loadOriginal(item) {
        if (!item.full || item.full === item.src || img.getAttribute('src') === item.full) return;
        root.classList.add('is-loading');
        const original = new Image();
        original.src = item.full;
        (original.decode ? original.decode() : Promise.resolve()).catch(() => {}).then(() => {
            if (items[index] !== item) return;
            root.classList.remove('is-loading');
            if (original.naturalWidth) img.src = item.full;
        });
    }

    function resetZoom(animate = true) {
        view.scale = 1;
        view.x = 0;
        view.y = 0;
        applyView(animate);
    }

    function toggleZoom(clientX, clientY) {
        if (view.scale > 1) {
            resetZoom();
        } else {
            const rect = img.getBoundingClientRect();
            zoomAt(clientX ?? rect.left + rect.width / 2, clientY ?? rect.top + rect.height / 2);
        }
    }

    /* ---------- Указатель: клик, перетаскивание, свайп ---------- */
    let pointer = null;

    stage.addEventListener('pointerdown', (event) => {
        if (event.button !== 0) return;
        pointer = { id: event.pointerId, startX: event.clientX, startY: event.clientY, viewX: view.x, viewY: view.y, moved: false, onImage: event.target === img };
        stage.setPointerCapture(event.pointerId);
    });

    stage.addEventListener('pointermove', (event) => {
        if (!pointer || pointer.id !== event.pointerId) return;
        const dx = event.clientX - pointer.startX;
        const dy = event.clientY - pointer.startY;
        if (!pointer.moved && Math.hypot(dx, dy) > 6) pointer.moved = true;
        if (!pointer.moved) return;

        if (view.scale > 1) {
            view.x = pointer.viewX + dx;
            view.y = pointer.viewY + dy;
            clampView();
            applyView(false);
        } else {
            root.classList.add('is-swiping');
            img.style.transform = `translateX(${dx}px)`;
        }
    });

    const endPointer = (event) => {
        if (!pointer || pointer.id !== event.pointerId) return;
        const dx = event.clientX - pointer.startX;
        const { moved, onImage } = pointer;
        pointer = null;
        root.classList.remove('is-panning', 'is-swiping');

        if (event.type === 'pointercancel') {
            if (view.scale === 1) resetZoom();
            return;
        }
        if (!moved) {
            if (onImage) toggleZoom(event.clientX, event.clientY);
            else if (view.scale === 1) close(); // клик по пустому месту вокруг фото
            return;
        }
        if (view.scale === 1) {
            if (Math.abs(dx) > 60) (dx < 0 ? next : prev)();
            else resetZoom();
        }
    };
    stage.addEventListener('pointerup', endPointer);
    stage.addEventListener('pointercancel', endPointer);

    /* ---------- Колесо мыши: листание ---------- */
    let wheelDelta = 0;
    let wheelLock = 0;
    root.addEventListener('wheel', (event) => {
        event.preventDefault();
        if (event.target.closest('.lb-thumbs')) {
            thumbs.scrollLeft += event.deltaY + event.deltaX;
            return;
        }
        const now = Date.now();
        if (now < wheelLock) return;
        wheelDelta += Math.abs(event.deltaY) > Math.abs(event.deltaX) ? event.deltaY : event.deltaX;
        if (Math.abs(wheelDelta) >= 40) {
            (wheelDelta > 0 ? next : prev)();
            wheelDelta = 0;
            wheelLock = now + 350;
        }
    }, { passive: false });

    /* ---------- Слайдшоу ---------- */
    function restartProgress() {
        progress.classList.remove('is-running');
        void progress.offsetWidth;
        progress.classList.add('is-running');
        clearTimeout(playTimer);
        playTimer = setTimeout(next, SLIDE_DELAY);
    }

    function startSlideshow() {
        root.classList.add('is-playing');
        root.style.setProperty('--lb-delay', SLIDE_DELAY + 'ms');
        playTimer = -1;
        restartProgress();
    }

    function stopSlideshow() {
        clearTimeout(playTimer);
        playTimer = null;
        root.classList.remove('is-playing');
        progress.classList.remove('is-running');
    }

    /* ---------- Кнопки ---------- */
    const actions = {
        close,
        next,
        prev,
        zoom: () => toggleZoom(),
        play: () => (playTimer ? stopSlideshow() : startSlideshow()),
        full: () => (document.fullscreenElement ? document.exitFullscreen() : root.requestFullscreen?.())?.catch?.(() => {}),
        thumbs: (button) => {
            const hidden = root.classList.toggle('no-thumbs');
            button.setAttribute('aria-pressed', String(!hidden));
        },
    };

    root.addEventListener('click', (event) => {
        const thumb = event.target.closest('.lb-thumb');
        if (thumb) return show(Number(thumb.dataset.index));
        const button = event.target.closest('[data-act]');
        if (button) actions[button.dataset.act](button);
    });

    document.addEventListener('keydown', (event) => {
        if (root.hidden) return;
        const keys = { Escape: close, ArrowRight: next, ArrowLeft: prev };
        if (keys[event.key]) {
            event.preventDefault();
            keys[event.key]();
        } else if (event.key === 'Tab') {
            // Фокус не уходит из окна просмотра.
            const focusable = [...root.querySelectorAll('.lb-tools .lb-btn, .lb-nav, .lb-thumb')].filter((el) => el.offsetParent);
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    });

    window.addEventListener('resize', () => { if (!root.hidden && view.scale > 1) { clampView(); applyView(false); } });

    /* ---------- Подключение к фото «Все работы» ---------- */
    document.addEventListener('click', (event) => {
        const link = event.target.closest('.film-more .strip-photo');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.button !== 0) return;
        event.preventDefault();
        const links = [...link.closest('.film-more').querySelectorAll('.strip-photo')];
        open(links.map((a) => ({
            src: a.dataset.view || a.getAttribute('href'),          // облегчённая копия для просмотра
            full: a.getAttribute('href'),                            // оригинал для увеличения
            fullWidth: Number(a.dataset.width) || 0,
            thumb: a.querySelector('img')?.getAttribute('src') || a.getAttribute('href'),
            caption: a.title,
            group: a.closest('.object')?.querySelector('h4')?.textContent.trim() || '',
        })), links.indexOf(link));
    });
})();
