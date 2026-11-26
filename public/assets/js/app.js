/**
 * SMARTA — interaksi UI dasar.
 * Drawer sidebar, dropdown profil, toast, toggle password, tombol submit.
 * Semua elemen memakai atribut data-* agar tidak bergantung pada struktur DOM.
 */
(function () {
    'use strict';

    var $ = function (selector, root) {
        return (root || document).querySelector(selector);
    };

    var $$ = function (selector, root) {
        return Array.prototype.slice.call((root || document).querySelectorAll(selector));
    };

    /* Ikon Lucide */
    if (window.lucide && typeof window.lucide.createIcons === 'function') {
        window.lucide.createIcons();
    }

    /* Drawer sidebar (mobile) */
    var sidebar = $('[data-sidebar]');
    var overlay = $('[data-drawer-overlay]');

    function openDrawer() {
        if (!sidebar || !overlay) {
            return;
        }
        sidebar.classList.remove('-translate-x-full');
        overlay.classList.remove('hidden');
    }

    function closeDrawer() {
        if (!sidebar || !overlay) {
            return;
        }
        sidebar.classList.add('-translate-x-full');
        overlay.classList.add('hidden');
    }

    $$('[data-drawer-open]').forEach(function (button) {
        button.addEventListener('click', openDrawer);
    });

    $$('[data-drawer-close]').forEach(function (button) {
        button.addEventListener('click', closeDrawer);
    });

    if (overlay) {
        overlay.addEventListener('click', closeDrawer);
    }

    /* Dropdown (profil) */
    function closeDropdowns(except) {
        $$('[data-dropdown-panel]').forEach(function (panel) {
            if (panel !== except) {
                panel.classList.add('hidden');
            }
        });
        $$('[data-dropdown-toggle]').forEach(function (toggle) {
            toggle.setAttribute('aria-expanded', 'false');
        });
    }

    $$('[data-dropdown-toggle]').forEach(function (toggle) {
        toggle.addEventListener('click', function (event) {
            event.stopPropagation();
            var panel = $('[data-dropdown-panel]', toggle.closest('[data-dropdown]') || document);
            if (!panel) {
                return;
            }
            var willOpen = panel.classList.contains('hidden');
            closeDropdowns(panel);
            panel.classList.toggle('hidden', !willOpen);
            toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        });
    });

    document.addEventListener('click', function () {
        closeDropdowns(null);
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeDropdowns(null);
            closeDrawer();
        }
    });

    /* Toast: tutup manual + otomatis */
    $$('[data-toast]').forEach(function (toast) {
        var close = $('[data-toast-close]', toast);

        function dismiss() {
            toast.classList.add('opacity-0', 'translate-y-1', 'transition', 'duration-200');
            window.setTimeout(function () {
                toast.remove();
            }, 200);
        }

        if (close) {
            close.addEventListener('click', dismiss);
        }

        window.setTimeout(dismiss, 6000);
    });

    /* Toggle lihat password */
    $$('[data-pw-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
            var input = document.getElementById(button.getAttribute('data-pw-toggle'));
            if (!input) {
                return;
            }
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.setAttribute('aria-pressed', show ? 'true' : 'false');
            button.textContent = show ? 'Sembunyi' : 'Lihat';
        });
    });

    /* Konfirmasi tindakan destruktif (hapus, dll.) */
    $$('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.getAttribute('data-confirm') || 'Lanjutkan tindakan ini?')) {
                event.preventDefault();
            }
        });
    });

    /* Cegah klik ganda pada form */
    $$('form[data-submit-once]').forEach(function (form) {
        form.addEventListener('submit', function () {
            var button = form.querySelector('button[type="submit"]');
            if (!button || button.disabled) {
                return;
            }
            button.disabled = true;
            button.classList.add('opacity-70');
            button.setAttribute('aria-busy', 'true');
        });
    });
})();
