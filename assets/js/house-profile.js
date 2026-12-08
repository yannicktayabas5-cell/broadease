(() => {
    const tabList = document.querySelector('.property-section-nav[role="tablist"]');
    if (!tabList) {
        return;
    }

    const tabs = Array.from(tabList.querySelectorAll('[role="tab"]'));

    const activateTab = (tab, moveFocus = false) => {
        const panelId = tab.getAttribute('aria-controls');
        const panel = panelId ? document.getElementById(panelId) : null;
        if (!panel) {
            return;
        }

        tabs.forEach(candidate => {
            const selected = candidate === tab;
            candidate.setAttribute('aria-selected', String(selected));
            candidate.tabIndex = selected ? 0 : -1;

            const controlledPanel = document.getElementById(candidate.getAttribute('aria-controls'));
            if (controlledPanel) {
                controlledPanel.hidden = !selected;
            }
        });

        if (moveFocus) {
            tab.focus();
        }

        window.dispatchEvent(new CustomEvent('house-profile:tabshown', {
            detail: { panelId }
        }));
    };

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => activateTab(tab));
        tab.addEventListener('keydown', event => {
            let nextIndex = index;
            if (event.key === 'ArrowRight') {
                nextIndex = (index + 1) % tabs.length;
            } else if (event.key === 'ArrowLeft') {
                nextIndex = (index - 1 + tabs.length) % tabs.length;
            } else if (event.key === 'Home') {
                nextIndex = 0;
            } else if (event.key === 'End') {
                nextIndex = tabs.length - 1;
            } else {
                return;
            }

            event.preventDefault();
            activateTab(tabs[nextIndex], true);
        });
    });

    const roomTrack = document.querySelector('#property-room-track');
    const previousRooms = document.querySelector('[data-room-prev]');
    const nextRooms = document.querySelector('[data-room-next]');

    if (roomTrack && previousRooms && nextRooms) {
        const updateRoomControls = () => {
            const maxScroll = roomTrack.scrollWidth - roomTrack.clientWidth;
            previousRooms.disabled = roomTrack.scrollLeft <= 1;
            nextRooms.disabled = maxScroll <= 1 || roomTrack.scrollLeft >= maxScroll - 1;
        };

        const scrollRoom = direction => {
            const firstCard = roomTrack.querySelector('.property-room-card');
            if (!firstCard) {
                return;
            }

            const gap = Number.parseFloat(getComputedStyle(roomTrack).gap) || 0;
            const distance = firstCard.getBoundingClientRect().width + gap;
            roomTrack.scrollBy({
                left: direction * distance,
                behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'
            });
        };

        previousRooms.addEventListener('click', () => scrollRoom(-1));
        nextRooms.addEventListener('click', () => scrollRoom(1));
        roomTrack.addEventListener('scroll', updateRoomControls, { passive: true });
        window.addEventListener('resize', updateRoomControls);
        window.addEventListener('house-profile:tabshown', event => {
            if (event.detail.panelId === 'property-rooms') {
                updateRoomControls();
            }
        });
        updateRoomControls();
    }

    const photoViewer = document.querySelector('[data-photo-viewer]');
    const photoViewerImage = photoViewer?.querySelector('[data-photo-viewer-image]');
    const photoViewerCaption = photoViewer?.querySelector('[data-photo-viewer-caption]');
    const photoViewerCount = photoViewer?.querySelector('[data-photo-viewer-count]');
    const photoButtons = Array.from(document.querySelectorAll('[data-photo-viewer-open]'));

    if (photoViewer && photoViewerImage && photoViewerCaption && photoViewerCount && photoButtons.length > 0) {
        let currentPhotoIndex = 0;
        let lastTrigger = null;

        const showPhoto = index => {
            currentPhotoIndex = (index + photoButtons.length) % photoButtons.length;
            const button = photoButtons[currentPhotoIndex];
            const image = button.querySelector('img');
            const caption = button.closest('figure')?.querySelector('figcaption')?.textContent?.trim() || '';

            if (!image) {
                return;
            }

            photoViewerImage.src = image.currentSrc || image.src;
            photoViewerImage.alt = caption;
            photoViewerCaption.textContent = caption;
            photoViewerCount.textContent = `${currentPhotoIndex + 1} of ${photoButtons.length}`;
        };

        const closePhotoViewer = () => {
            photoViewer.hidden = true;
            if (lastTrigger instanceof HTMLElement) {
                lastTrigger.focus();
            }
        };

        photoButtons.forEach((button, index) => {
            button.addEventListener('click', () => {
                lastTrigger = button;
                showPhoto(index);
                photoViewer.hidden = false;
                photoViewer.querySelector('[data-photo-viewer-close]')?.focus();
            });
        });

        photoViewer.querySelector('[data-photo-viewer-close]')?.addEventListener('click', closePhotoViewer);
        photoViewer.querySelector('[data-photo-viewer-previous]')?.addEventListener('click', () => showPhoto(currentPhotoIndex - 1));
        photoViewer.querySelector('[data-photo-viewer-next]')?.addEventListener('click', () => showPhoto(currentPhotoIndex + 1));

        photoViewer.addEventListener('click', event => {
            if (event.target === photoViewer) {
                closePhotoViewer();
            }
        });

        photoViewer.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                closePhotoViewer();
            } else if (event.key === 'ArrowLeft') {
                event.preventDefault();
                showPhoto(currentPhotoIndex - 1);
            } else if (event.key === 'ArrowRight') {
                event.preventDefault();
                showPhoto(currentPhotoIndex + 1);
            }
        });
    }
})();
