(() => {
    const page = document.body;
    const main = document.querySelector('main');
    const nav = document.querySelector('.navbar-public-floating');
    const navList = nav?.querySelector('.navbar-nav');
    const pageTextSelector = [
        'main h1',
        '.homepage-hero-copy > .hero-eyebrow',
        '.homepage-hero-copy > h1',
        '.homepage-hero-copy > .lead',
        '.homepage-hero-copy > .hero-actions',
        '.auth-story .section-kicker',
        '.auth-story > p',
        '.auth-story .auth-location',
        '.auth-form-panel > .section-kicker',
        '.auth-form-panel > h2',
        '.auth-form-panel > p',
        '.house-discovery-heading .section-kicker',
        '.house-discovery-heading h1',
        '.house-discovery-heading p',
        '.house-discovery-room-link',
        '.listing-heading .section-kicker',
        '.listing-heading h1',
        '.listing-heading p',
        '.map-heading .section-kicker',
        '.map-heading h1',
        '.map-heading p',
        '.map-heading > a',
        '.property-profile-heading h1',
        '.property-profile-heading .house-directory-location',
        '.property-heading-actions',
        '.room-page-heading .section-kicker',
        '.room-page-heading h1',
        '.room-page-heading > p'
    ].join(', ');

    if (!page.classList.contains('public-site') || !nav || !navList) {
        return;
    }

    const positionIndicator = link => {
        if (!(link instanceof HTMLElement) || link.getClientRects().length === 0) {
            return;
        }

        const navBounds = navList.getBoundingClientRect();
        const linkBounds = link.getBoundingClientRect();
        navList.style.setProperty('--nav-indicator-left', `${linkBounds.left - navBounds.left}px`);
        navList.style.setProperty('--nav-indicator-top', `${linkBounds.top - navBounds.top}px`);
        navList.style.setProperty('--nav-indicator-width', `${linkBounds.width}px`);
        navList.style.setProperty('--nav-indicator-height', `${linkBounds.height}px`);
        navList.classList.add('has-sliding-indicator');
    };

    positionIndicator(navList.querySelector('.nav-link.active'));

    const referrer = document.referrer === '' ? null : new URL(document.referrer);
    const currentPage = new URL(window.location.href);
    const navigationType = performance.getEntriesByType('navigation')[0]?.type;
    const sameOriginNavigation = referrer?.origin === currentPage.origin
        && navigationType === 'navigate';
    const arrivedAtHome = sameOriginNavigation
        && currentPage.pathname.endsWith('/index.php')
        && !referrer.pathname.endsWith('/index.php');
    const arrivedAtHouses = sameOriginNavigation
        && currentPage.pathname.endsWith('/houses.php')
        && referrer.pathname.endsWith('/index.php');

    if (arrivedAtHome && main) {
        const hero = main.querySelector('.homepage-hero');
        hero?.animate(
            [
                { transform: 'translateY(-100%)' },
                { transform: 'translateY(0)' }
            ],
            {
                duration: 620,
                easing: 'cubic-bezier(0.76, 0, 0.24, 1)'
            }
        );
    } else if (arrivedAtHouses) {
        const curtain = document.createElement('div');
        curtain.className = 'public-transition-curtain';
        curtain.setAttribute('aria-hidden', 'true');
        document.body.append(curtain);

        const openingAnimation = curtain.animate(
            [
                { transform: 'translateY(0)' },
                { transform: 'translateY(-100%)' }
            ],
            {
                duration: 620,
                easing: 'cubic-bezier(0.76, 0, 0.24, 1)'
            }
        );
        openingAnimation.addEventListener('finish', () => curtain.remove(), { once: true });
    } else if (sameOriginNavigation && main) {
        const targets = Array.from(main.querySelectorAll(pageTextSelector))
            .filter(target => target.getClientRects().length > 0);

        targets.forEach((target, index) => {
            target.animate(
                [
                    { opacity: 0, transform: 'translateY(0.5rem)' },
                    { opacity: 1, transform: 'translateY(0)' }
                ],
                {
                    duration: 280,
                    delay: index * 35,
                    easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
                    fill: 'backwards'
                }
            );
        });
    }

    nav.addEventListener('shown.bs.collapse', () => {
        positionIndicator(navList.querySelector('.nav-link.active'));
    });


    window.addEventListener('resize', () => {
        positionIndicator(navList.querySelector('.nav-link.active'));
    });
})();
