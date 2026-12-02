<script nonce="{{ $cspNonce ?? '' }}">
(function () {
    function bindArchiveAutoFilter(scope) {
        (scope || document).querySelectorAll('input[data-auto-filter]').forEach(function (input) {
            if (input.dataset.archiveFilterBound === '1') return;
            input.dataset.archiveFilterBound = '1';
            let timer = null;
            input.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(function () {
                    if (input.value !== input.defaultValue && input.form) {
                        input.form.requestSubmit();
                    }
                }, 350);
            });
        });
    }

    window.navigateArchiveWorkspace = function (targetUrl, pushHistory = true) {
        if (typeof window.pjaxNavigate === 'function') {
            return window.pjaxNavigate(targetUrl, pushHistory);
        }
        window.location.href = targetUrl;
    };

    function initArchiveWorkspace() {
        bindArchiveAutoFilter(document.getElementById('archive-workspace') || document);
        if (typeof window.initArchiveScrollIndicator === 'function') {
            window.initArchiveScrollIndicator();
        }
    }

    if (!window.__archiveWorkspaceBound) {
        window.__archiveWorkspaceBound = true;
        document.addEventListener('uas:page-load', initArchiveWorkspace);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initArchiveWorkspace, { once: true });
    } else {
        initArchiveWorkspace();
    }
})();
</script>
