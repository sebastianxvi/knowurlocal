(() => {
    'use strict';

    const sectionSelectors = [
        '.landing-page .landing-hero',
        '.landing-page .landing-section',
        '.landing-page .landing-arrive',
        '.about-page .about-hero',
        '.about-page .about-section',
        'body.auth-ambient-page',
    ];

    const panelSelectors = [
        'body.auth-ambient-page .overlay-panel',
        'body.auth-ambient-page .recovery-panel',
        'body.auth-ambient-page .auth-brand-panel',
    ];

    const glyphPool = [
        'ph-sparkle',
        'ph-path',
        'ph-map-pin',
        'ph-crosshair',
        'ph-star',
        'ph-navigation-arrow',
        'ph-map-trifold',
        'ph-globe',
    ];

    const placements = [
        { left: '2%', top: '9%', size: '19px' },
        { left: '19%', top: '18%', size: '22px' },
        { left: '42%', top: '8%', size: '24px' },
        { right: '2%', top: '16%', size: '19px' },
        { left: '7%', top: '31%', size: '18px' },
        { left: '63%', top: '27%', size: '24px' },
        { right: '17%', top: '39%', size: '20px' },
        { left: '2%', top: '52%', size: '23px' },
        { left: '24%', top: '59%', size: '18px' },
        { right: '4%', top: '62%', size: '21px' },
        { left: '48%', top: '73%', size: '18px' },
        { right: '26%', top: '69%', size: '22px' },
        { left: '5%', bottom: '8%', size: '20px' },
        { left: '39%', bottom: '5%', size: '23px' },
        { right: '8%', bottom: '9%', size: '19px' },
        { right: '39%', bottom: '20%', size: '20px' },
    ];

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const compactViewport = window.matchMedia('(max-width: 760px), (pointer: coarse)');
    const deviceMemory = Number(navigator.deviceMemory) || 0;
    const hardwareConcurrency = Number(navigator.hardwareConcurrency) || 0;
    const lowPowerDevice = (deviceMemory > 0 && deviceMemory <= 4) ||
        (hardwareConcurrency > 0 && hardwareConcurrency <= 4);
    const mobilePlacementIndexes = [0, 3, 7, 9, 12, 14];
    const lowPowerPlacementIndexes = [0, 2, 4, 6, 8, 10, 12, 14];
    const glyphs = [];
    const visibleGlyphs = new Set();
    const visibilityObserver = 'IntersectionObserver' in window
        ? new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) visibleGlyphs.add(entry.target);
                else visibleGlyphs.delete(entry.target);
            });
        }, { rootMargin: '120px 0px' })
        : null;
    let pointerFrame = 0;
    let pointer = null;
    let touchResetTimer = 0;

    function addLayer(section, sectionIndex, layerOwnerClass = 'ambient-effects-section') {
        if (section.querySelector(':scope > .ambient-effects-layer')) return;

        const layer = document.createElement('div');
        layer.className = 'ambient-effects-layer';
        layer.setAttribute('aria-hidden', 'true');

        if (
            layerOwnerClass === 'ambient-effects-panel'
            || section.classList.contains('landing-arrive')
            || section.classList.contains('about-cta')
        ) {
            section.dataset.ambientTone = 'dark';
        }

        const placementIndexes = compactViewport.matches
            ? mobilePlacementIndexes
            : lowPowerDevice
                ? lowPowerPlacementIndexes
                : placements.map((_, index) => index);

        placementIndexes.forEach((placementIndex, glyphIndex) => {
            const iconCycle = Math.floor(glyphIndex / glyphPool.length);
            const iconName = glyphPool[(glyphIndex * 3 + sectionIndex + iconCycle * 2) % glyphPool.length];
            const glyph = document.createElement('span');
            const placement = placements[(placementIndex + sectionIndex) % placements.length];
            glyph.className = `ambient-effects-glyph${iconName === 'ph-path' ? ' ambient-effects-glyph--route' : ''}`;
            const { size, ...position } = placement;
            Object.assign(glyph.style, position);
            if (iconName !== 'ph-path') glyph.style.setProperty('--ambient-size', size);
            glyph.style.setProperty('--ambient-delay', `${-((sectionIndex * 1.1 + glyphIndex * 1.7) % 7)}s`);
            glyph.style.setProperty('--ambient-duration', `${7 + ((sectionIndex + glyphIndex) % 4)}s`);

            const icon = document.createElement('i');
            icon.className = `ph-light ${iconName}`;
            icon.setAttribute('aria-hidden', 'true');
            glyph.append(icon);
            layer.append(glyph);
            glyphs.push(glyph);
            visibilityObserver?.observe(glyph);
        });

        section.classList.add(layerOwnerClass);
        section.append(layer);
    }

    function updateGlyphs() {
        pointerFrame = 0;
        if (!pointer || reducedMotion.matches) return;

        const viewportHeight = window.innerHeight;
        const viewportWidth = window.innerWidth;
        const radius = pointer.type === 'touch' ? 220 : 190;

        (visibilityObserver ? visibleGlyphs : glyphs).forEach((glyph) => {
            const rect = glyph.getBoundingClientRect();
            if (rect.bottom < 0 || rect.top > viewportHeight || rect.right < 0 || rect.left > viewportWidth) return;

            const centerX = rect.left + rect.width / 2;
            const centerY = rect.top + rect.height / 2;
            const deltaX = centerX - pointer.x;
            const deltaY = centerY - pointer.y;
            const distance = Math.hypot(deltaX, deltaY);

            if (distance >= radius || distance === 0) {
                glyph.style.setProperty('--ambient-x', '0px');
                glyph.style.setProperty('--ambient-y', '0px');
                glyph.classList.remove('is-touched');
                return;
            }

            const force = (1 - distance / radius) * (pointer.type === 'touch' ? 36 : 30);
            glyph.style.setProperty('--ambient-x', `${(deltaX / distance * force).toFixed(1)}px`);
            glyph.style.setProperty('--ambient-y', `${(deltaY / distance * force).toFixed(1)}px`);
            if (pointer.type === 'touch') glyph.classList.add('is-touched');
        });
    }

    function queuePointerUpdate(event) {
        if (reducedMotion.matches) return;
        pointer = { x: event.clientX, y: event.clientY, type: event.pointerType || 'mouse' };
        if (!pointerFrame) pointerFrame = window.requestAnimationFrame(updateGlyphs);
    }

    function resetPointer() {
        pointer = null;
        glyphs.forEach((glyph) => {
            glyph.style.setProperty('--ambient-x', '0px');
            glyph.style.setProperty('--ambient-y', '0px');
            glyph.classList.remove('is-touched');
        });
    }

    function initialize() {
        const sections = document.querySelectorAll(sectionSelectors.join(','));
        // Do not pass addLayer directly: forEach supplies the NodeList as its
        // third callback argument, which is reserved for the owner class.
        sections.forEach((section, index) => addLayer(section, index));
        const panels = document.querySelectorAll(panelSelectors.join(','));
        panels.forEach((panel, index) => {
            addLayer(panel, sections.length + index, 'ambient-effects-panel');
        });
        if (
            !glyphs.length ||
            reducedMotion.matches ||
            compactViewport.matches ||
            lowPowerDevice
        ) return;

        document.addEventListener('pointermove', queuePointerUpdate, { passive: true });
        document.addEventListener('pointerdown', (event) => {
            queuePointerUpdate(event);
            if (event.pointerType === 'touch') {
                window.clearTimeout(touchResetTimer);
                touchResetTimer = window.setTimeout(resetPointer, 850);
            }
        }, { passive: true });
        document.addEventListener('pointerup', (event) => {
            if (event.pointerType !== 'touch') resetPointer();
        }, { passive: true });
        window.addEventListener('blur', resetPointer);
        window.addEventListener('scroll', () => {
            if (pointer && !pointerFrame) pointerFrame = window.requestAnimationFrame(updateGlyphs);
        }, { passive: true });
        reducedMotion.addEventListener?.('change', (event) => {
            if (event.matches) resetPointer();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize, { once: true });
    } else {
        initialize();
    }
})();
