(() => {
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // Без этого Safari на iPhone не показывает стиль :active при нажатии на кнопки.
    document.addEventListener('touchstart', () => {}, { passive: true });

    /* ---------- Виньетки у краёв горизонтальной прокрутки ----------
     * Край блока растворяется, если за ним спрятан контент.
     * Классы has-more-start / has-more-end включают виньетку слева / справа (стили — .scroll-fade).
     * Функция доступна и просмотрщику фото (lightbox.js) для ленты миниатюр.
     */
    window.scrollFade = (el) => {
        el.classList.add('scroll-fade');
        const update = () => {
            const max = el.scrollWidth - el.clientWidth;
            el.classList.toggle('has-more-start', el.scrollLeft > 2);
            el.classList.toggle('has-more-end', el.scrollLeft < max - 2);
        };
        el.addEventListener('scroll', update, { passive: true });
        // Размер блока меняется при повороте экрана и открытии просмотрщика, содержимое — при загрузке фото и смене миниатюр.
        new ResizeObserver(update).observe(el);
        new MutationObserver(update).observe(el, { childList: true });
        el.addEventListener('load', update, true);
        update();
    };
    document.querySelectorAll('.gallery-nav-inner, .object-strip').forEach(window.scrollFade);

    /* ---------- До/после: диагональный разделитель ----------
     * Линия разделителя: x + y = c (в процентах ширины/высоты блока), c ∈ [0; 200].
     * При c = 100 линия идёт из правого верхнего угла в левый нижний.
     * Слева-сверху — «до», справа-снизу — «после».
     */
    document.querySelectorAll('[data-compare]').forEach((figure) => {
        const line = figure.querySelector('.compare-line line');
        const handle = figure.querySelector('.compare-handle');

        const setPosition = (c) => {
            c = Math.min(200, Math.max(0, c));
            figure.style.setProperty('--c', c);
            line.setAttribute('x1', c);
            line.setAttribute('x2', c - 100);
            handle.setAttribute('aria-valuenow', Math.round(c / 2));
        };

        const positionFromEvent = (event) => {
            const rect = figure.getBoundingClientRect();
            const x = ((event.clientX - rect.left) / rect.width) * 100;
            const y = ((event.clientY - rect.top) / rect.height) * 100;
            setPosition(x + y);
        };

        figure.addEventListener('pointerdown', (event) => {
            if (event.button !== 0) return;
            figure.setPointerCapture(event.pointerId);
            figure.classList.add('is-dragging');
            positionFromEvent(event);
        });
        figure.addEventListener('pointermove', (event) => {
            if (figure.hasPointerCapture(event.pointerId)) positionFromEvent(event);
        });
        const stop = () => figure.classList.remove('is-dragging');
        figure.addEventListener('pointerup', stop);
        figure.addEventListener('pointercancel', stop);

        handle.addEventListener('keydown', (event) => {
            const current = parseFloat(figure.style.getPropertyValue('--c')) || 100;
            const step = event.shiftKey ? 20 : 6;
            const keys = { ArrowLeft: -step, ArrowUp: -step, ArrowRight: step, ArrowDown: step, Home: -200, End: 200 };
            if (!(event.key in keys)) return;
            event.preventDefault();
            setPosition(current + keys[event.key]);
        });

        setPosition(100);
    });

    /* ---------- Разворот остальных фото вида плёнки ---------- */
    document.querySelectorAll('.more-toggle').forEach((button) => {
        const panel = document.getElementById(button.getAttribute('aria-controls'));
        const label = button.querySelector('.more-label');
        if (!panel) return;

        button.addEventListener('click', () => {
            const open = button.getAttribute('aria-expanded') !== 'true';
            button.setAttribute('aria-expanded', String(open));
            panel.hidden = !open;
            label.textContent = open ? button.dataset.labelClose : button.dataset.labelOpen;
            if (open) {
                panel.querySelectorAll('.object-strip').forEach(updateArrows);
            } else {
                // После сворачивания возвращаем к заголовку блока, если он ушёл под шапку
                const block = button.closest('.film-block');
                const offset = parseFloat(getComputedStyle(document.documentElement).scrollPaddingTop) || 0;
                if (block.getBoundingClientRect().top < offset) {
                    block.scrollIntoView({ behavior: reducedMotion ? 'auto' : 'smooth' });
                }
            }
        });
    });

    /* ---------- Горизонтальная прокрутка фото объекта ---------- */
    function updateArrows(strip) {
        const wrap = strip.parentElement;
        const maxScroll = strip.scrollWidth - strip.clientWidth;
        wrap.querySelector('.strip-prev').disabled = strip.scrollLeft <= 2;
        wrap.querySelector('.strip-next').disabled = strip.scrollLeft >= maxScroll - 2;
    }

    document.querySelectorAll('.object-strip').forEach((strip) => {
        const wrap = strip.parentElement;
        const scrollBy = (direction) => strip.scrollBy({ left: direction * strip.clientWidth * 0.8, behavior: reducedMotion ? 'auto' : 'smooth' });
        wrap.querySelector('.strip-prev').addEventListener('click', () => scrollBy(-1));
        wrap.querySelector('.strip-next').addEventListener('click', () => scrollBy(1));
        strip.addEventListener('scroll', () => updateArrows(strip), { passive: true });
        strip.querySelectorAll('img').forEach((img) => img.addEventListener('load', () => updateArrows(strip)));
        window.addEventListener('resize', () => updateArrows(strip));
        updateArrows(strip);
    });

    /* ---------- Подсветка активного раздела в навигации ---------- */
    const nav = document.querySelector('.gallery-nav');
    const navInner = document.querySelector('.gallery-nav-inner');
    const links = [...document.querySelectorAll('.nav-link')];
    const sections = links.map((link) => document.getElementById(link.hash.slice(1)));
    let activeLink = null;
    let lockedUntil = 0; // пока идёт прокрутка по клику, подсветку не пересчитываем

    const navOffset = () => (nav ? nav.offsetHeight : 0) + 16;

    // Прокручиваем только ленту меню по горизонтали, мгновенно и лишь если пункт скрыт:
    // плавная прокрутка меню в Chrome обрывает плавную прокрутку страницы.
    const revealInNav = (link) => {
        const visibleLeft = navInner.scrollLeft;
        const visibleRight = visibleLeft + navInner.clientWidth;
        if (link.offsetLeft >= visibleLeft && link.offsetLeft + link.offsetWidth <= visibleRight) return;
        navInner.scrollLeft = Math.max(0, link.offsetLeft - (navInner.clientWidth - link.offsetWidth) / 2);
    };

    const setActive = (link) => {
        if (link === activeLink) return;
        if (activeLink) activeLink.classList.remove('is-active');
        activeLink = link;
        if (link) {
            link.classList.add('is-active');
            revealInNav(link);
        }
    };

    // Активен последний раздел, верх которого прошёл линию на трети экрана под меню.
    const updateActive = () => {
        if (Date.now() < lockedUntil) return;
        const line = navOffset() + window.innerHeight * 0.3;
        let current = null;
        sections.forEach((section, i) => {
            if (section && section.getBoundingClientRect().top <= line) current = links[i];
        });
        setActive(current);
    };

    let ticking = false;
    window.addEventListener('scroll', () => {
        if (ticking) return;
        ticking = true;
        requestAnimationFrame(() => { ticking = false; updateActive(); });
    }, { passive: true });
    window.addEventListener('scrollend', () => { lockedUntil = 0; updateActive(); });
    window.addEventListener('resize', updateActive);

    links.forEach((link, i) => {
        link.addEventListener('click', (event) => {
            const section = sections[i];
            if (!section) return;
            event.preventDefault();
            setActive(link);
            lockedUntil = Date.now() + 1500;
            const top = section.getBoundingClientRect().top + window.scrollY - navOffset();
            window.scrollTo({ top, behavior: reducedMotion ? 'auto' : 'smooth' });
            history.replaceState(null, '', link.hash);
        });
    });
    updateActive();

    /* ---------- Футер с контактами: показываем, когда шапка ушла за экран ---------- */
    const header = document.querySelector('.site-header');
    if (header) {
        new IntersectionObserver(([entry]) => {
            document.documentElement.classList.toggle('footer-shown', !entry.isIntersecting);
        }).observe(header);
    }
    const toTop = document.querySelector('.footer-top');
    if (toTop) {
        toTop.addEventListener('click', () => window.scrollTo({ top: 0, behavior: reducedMotion ? 'auto' : 'smooth' }));
    }
})();
