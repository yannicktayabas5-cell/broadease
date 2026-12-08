    <a class="back-to-top" id="backToTop" href="#pageTop" aria-label="Back to top" title="Back to top" hidden>
        <i class="bi bi-arrow-up" aria-hidden="true"></i>
    </a>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const mainNav = document.getElementById('mainNav');
        const mainNavToggle = document.querySelector('.navbar-toggler[aria-controls="mainNav"]');
        const backToTop = document.getElementById('backToTop');

        if (mainNav && mainNavToggle) {
            document.addEventListener('pointerdown', event => {
                if (!(event.target instanceof Node)
                    || !mainNav.classList.contains('show')
                    || mainNav.contains(event.target)
                    || mainNavToggle.contains(event.target)) {
                    return;
                }

                bootstrap.Collapse.getOrCreateInstance(mainNav).hide();
            });

            document.addEventListener('keydown', event => {
                if (event.key !== 'Escape' || !mainNav.classList.contains('show')) {
                    return;
                }

                bootstrap.Collapse.getOrCreateInstance(mainNav).hide();
                mainNavToggle.focus();
            });
        }

        const accountModal = document.getElementById('accountModal');

        if (accountModal) {
            const setAccountView = view => {
                const isRegister = view === 'register';
                const isForgot = view === 'forgot';
                const loginPanel = document.getElementById('accountLoginPanel');
                const registerPanel = document.getElementById('accountRegisterPanel');
                const forgotPanel = document.getElementById('accountForgotPanel');
                const loginTab = document.getElementById('accountLoginTab');
                const registerTab = document.getElementById('accountRegisterTab');

                if (!loginPanel || !registerPanel || !forgotPanel || !loginTab || !registerTab) return;

                loginPanel.hidden = !view || (!isRegister && !isForgot) ? false : true;
                registerPanel.hidden = !isRegister;
                forgotPanel.hidden = !isForgot;

                loginPanel.classList.toggle('active', !isRegister && !isForgot);
                registerPanel.classList.toggle('active', isRegister);
                forgotPanel.classList.toggle('active', isForgot);

                loginTab.classList.toggle('active', !isRegister && !isForgot);
                registerTab.classList.toggle('active', isRegister);
                loginTab.setAttribute('aria-selected', String(!isRegister && !isForgot));
                registerTab.setAttribute('aria-selected', String(isRegister));

                loginTab.hidden = isForgot;
                registerTab.hidden = isForgot;

                const title = document.getElementById('accountModalTitle');
                if (title) title.textContent = isRegister ? 'Create your account' : 'Welcome back';
            };

            document.querySelectorAll('[data-account-view]').forEach(control => {
                control.addEventListener('click', () => setAccountView(control.dataset.accountView));
            });

            document.querySelectorAll('[data-password-toggle]').forEach(toggle => {
                toggle.addEventListener('click', () => {
                    const input = document.getElementById(toggle.dataset.passwordToggle);
                    const icon = toggle.querySelector('i');
                    if (!input || !icon) return;

                    const showPassword = input.type === 'password';
                    input.type = showPassword ? 'text' : 'password';
                    toggle.setAttribute('aria-pressed', String(showPassword));
                    toggle.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
                    icon.classList.toggle('bi-eye', !showPassword);
                    icon.classList.toggle('bi-eye-slash', showPassword);
                });
            });

            accountModal.addEventListener('show.bs.modal', event => {
                const triggerView = event.relatedTarget?.dataset?.accountView;
                setAccountView(triggerView === 'register' ? 'register' : triggerView === 'forgot' ? 'forgot' : 'login');
            });

            const registerHash = window.location.hash === '#register';
            if (registerHash) setAccountView('register');
        }

        if (backToTop) {
            const updateBackToTopVisibility = () => {
                backToTop.hidden = window.scrollY < 400;
            };

            window.addEventListener('scroll', updateBackToTopVisibility, { passive: true });
            updateBackToTopVisibility();
        }
    </script>
</body>
</html>
