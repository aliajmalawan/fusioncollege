// AdminCP - Shared sidebar toggle behaviour (mobile drawer)
(function() {
    document.addEventListener('DOMContentLoaded', function() {
        const sidebar = document.getElementById('adminSidebar');
        const backdrop = document.getElementById('sidebarBackdrop');
        const openBtn = document.getElementById('sidebarToggle');
        const closeBtn = document.getElementById('sidebarClose');

        if (!sidebar || !backdrop) return;

        function openSidebar() {
            sidebar.classList.add('is-open');
            backdrop.classList.add('is-open');
            if (openBtn) openBtn.setAttribute('aria-expanded', 'true');
        }

        function closeSidebar() {
            sidebar.classList.remove('is-open');
            backdrop.classList.remove('is-open');
            if (openBtn) openBtn.setAttribute('aria-expanded', 'false');
        }

        if (openBtn) openBtn.addEventListener('click', openSidebar);
        if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
        backdrop.addEventListener('click', closeSidebar);
    });
})();

// Ticking "Remove this photo" fades the preview so it's clear the image will go
document.addEventListener('change', function (e) {
    if (!e.target.matches('.remove-image input[type="checkbox"]')) return;
    var group = e.target.closest('.form-group');
    var preview = group && group.querySelector('img');
    if (preview) preview.style.opacity = e.target.checked ? '0.3' : '1';
});

// "Add ..." buttons: <a data-opens="#formCard"> shows a hidden form card in place, and a
// [data-closes] link inside that card (Cancel) hides it again. The links keep working without
// JavaScript (?add=1 opens the form on the server side). Edit mode has no add button, so
// its Cancel stays a normal link back to the list.
(function () {
    document.querySelectorAll('a[data-opens]').forEach(btn => {
        const card = document.querySelector(btn.dataset.opens);
        if (!card) return;
        btn.addEventListener('click', e => {
            e.preventDefault();
            card.hidden = false;
            btn.hidden = true;
            btn.setAttribute('aria-expanded', 'true');
            const first = card.querySelector('input:not([type=hidden]):not([type=radio]):not([type=checkbox]), textarea, select');
            if (first) first.focus();
        });
        card.querySelectorAll('[data-closes]').forEach(cancel => {
            cancel.addEventListener('click', e => {
                e.preventDefault();
                const form = card.querySelector('form');
                if (form) form.reset();
                card.hidden = true;
                btn.hidden = false;
                btn.setAttribute('aria-expanded', 'false');
                btn.focus();
            });
        });
    });
})();
