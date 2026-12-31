/* Cricket Tournament Management System — vanilla JavaScript (no libraries) */
(function () {
    'use strict';

    /* ---------------- Mobile sidebar ---------------- */
    var sidebar = document.getElementById('sidebar');
    var overlay = document.getElementById('sidebarOverlay');
    var toggle = document.getElementById('menuToggle');

    function setSidebar(open) {
        if (!sidebar || !overlay || !toggle) {
            return;
        }
        sidebar.classList.toggle('open', open);
        overlay.hidden = !open;
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggle.setAttribute('aria-label', open ? 'Close navigation menu' : 'Open navigation menu');
        document.body.classList.toggle('nav-open', open);
    }

    if (sidebar && overlay && toggle) {
        toggle.addEventListener('click', function () {
            setSidebar(!sidebar.classList.contains('open'));
        });
        overlay.addEventListener('click', function () {
            setSidebar(false);
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                setSidebar(false);
            }
        });
        window.addEventListener('resize', function () {
            if (window.innerWidth > 1024) {
                setSidebar(false);
            }
        });
    }

    /* ---------------- Dismissible notifications ---------------- */
    document.querySelectorAll('[data-dismiss-alert]').forEach(function (button) {
        button.addEventListener('click', function () {
            var alert = button.closest('.alert');
            if (alert) {
                alert.remove();
            }
        });
    });

    // Success notifications fade away after a while; errors stay until dismissed.
    document.querySelectorAll('.flash-stack .alert-success').forEach(function (alert) {
        window.setTimeout(function () {
            alert.classList.add('alert-hide');
            window.setTimeout(function () {
                alert.remove();
            }, 320);
        }, 9000);
    });

    /* ---------------- Confirmation for destructive forms ---------------- */
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            var message = form.getAttribute('data-confirm') || 'Are you sure you want to continue?';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });

    /* ---------------- Login password visibility toggle ---------------- */
    document.querySelectorAll('[data-password-toggle]').forEach(function (button) {
        var target = document.querySelector(button.getAttribute('data-password-toggle'));
        if (!target) {
            return;
        }
        button.addEventListener('click', function () {
            var show = target.type === 'password';
            target.type = show ? 'text' : 'password';
            button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            button.classList.toggle('is-active', show);
        });
    });

    /* ---------------- Print report trigger ---------------- */
    document.querySelectorAll('[data-print-report]').forEach(function (button) {
        button.addEventListener('click', function () {
            window.print();
        });
    });

    /* ---------------- Disable submit buttons after submit ---------------- */
    document.querySelectorAll('form').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (event.defaultPrevented) {
                return;
            }
            var button = form.querySelector('button[type="submit"]');
            if (button) {
                window.setTimeout(function () {
                    button.disabled = true;
                }, 0);
            }
        });
    });
})();
