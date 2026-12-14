'use strict';

document.addEventListener('DOMContentLoaded', function () {
    // Confirmação em formulários de eliminação
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            var message = form.getAttribute('data-confirm') || 'Tem a certeza que pretende eliminar este registo?';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });

    // Toggle da sidebar em ecrãs pequenos no Painel Admin
    var toggleBtn = document.getElementById('sidebarToggle');
    var sidebar = document.getElementById('adminSidebar');
    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', function () {
            sidebar.classList.toggle('open');
        });
        document.addEventListener('click', function (event) {
            if (
                sidebar.classList.contains('open') &&
                !sidebar.contains(event.target) &&
                !toggleBtn.contains(event.target)
            ) {
                sidebar.classList.remove('open');
            }
        });
    }
});
