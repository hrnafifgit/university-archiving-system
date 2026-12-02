<script nonce="{{ $cspNonce ?? '' }}">
    if (!window.__archiveWorkspaceBound) {
        window.__archiveWorkspaceBound = true;
        let activeArchiveAbort = null;

        function setTopProgress(percent, visible) {
            const bar = document.getElementById('system-top-progress');
            if (!bar) return;
            bar.style.opacity = visible ? '1' : '0';
            bar.style.width = percent + '%';
        }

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

        async function executeArchiveScripts(container) {
            const cspNonce = document.querySelector('meta[name="csp-nonce"]')?.getAttribute('content') || '';
            const scripts = Array.from(container.querySelectorAll('script'));
            for (const oldScript of scripts) {
                const scriptType = (oldScript.type || '').trim().toLowerCase();
                if (scriptType === 'application/json' || scriptType === 'application/ld+json') {
                    continue;
                }
                if (oldScript.src) {
                    const alreadyLoaded = Array.from(document.scripts).some(
                        s => s !== oldScript && s.src === oldScript.src
                    );
                    if (!alreadyLoaded) {
                        await new Promise(function (resolve) {
                            const s = document.createElement('script');
                            s.src = oldScript.src;
                            if (cspNonce) s.nonce = cspNonce;
                            s.onload = resolve;
                            s.onerror = resolve;
                            document.head.appendChild(s);
                        });
                    }
                    oldScript.remove();
                    continue;
                }

                const code = oldScript.textContent || '';
                if (code.trim() !== '') {
                    const s = document.createElement('script');
                    if (cspNonce) s.nonce = cspNonce;
                    s.textContent = code;
                    document.body.appendChild(s);
                    s.remove();
                }
                oldScript.remove();
            }
        }

        window.navigateArchiveWorkspace = async function (targetUrl, pushHistory = true) {
            const workspace = document.getElementById('archive-workspace');
            if (!workspace) {
                window.location.href = targetUrl;
                return;
            }

            if (activeArchiveAbort) {
                activeArchiveAbort.abort();
            }
            activeArchiveAbort = new AbortController();

            workspace.classList.add('opacity-60');
            setTopProgress(65, true);

            try {
                const res = await fetch(targetUrl, {
                    method: 'GET',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'text/html',
                    },
                    signal: activeArchiveAbort.signal,
                });

                if (!res.ok) {
                    window.location.href = targetUrl;
                    return;
                }

                const html = await res.text();
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const nextWorkspace = doc.getElementById('archive-workspace');

                if (!nextWorkspace) {
                    window.location.href = targetUrl;
                    return;
                }

                if (doc.title) {
                    document.title = doc.title;
                }

                workspace.innerHTML = nextWorkspace.innerHTML;
                workspace.classList.remove('opacity-60');

                await executeArchiveScripts(workspace);
                bindArchiveAutoFilter(workspace);

                if (typeof window.initArchiveScrollIndicator === 'function') {
                    window.initArchiveScrollIndicator();
                }

                if (pushHistory && window.history && typeof window.history.pushState === 'function') {
                    window.history.pushState({ archiveWorkspaceUrl: targetUrl }, '', targetUrl);
                }

                setTopProgress(100, true);
                setTimeout(() => setTopProgress(0, false), 180);
            } catch (err) {
                if (err && err.name === 'AbortError') return;
                workspace.classList.remove('opacity-60');
                setTopProgress(0, false);
                window.location.href = targetUrl;
            }
        };

        document.addEventListener('click', function (e) {
            if (e.defaultPrevented || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || e.button !== 0) return;
            const link = e.target instanceof Element ? e.target.closest('#archive-workspace a[href]') : null;
            if (!link) return;
            if (link.target === '_blank' || link.hasAttribute('download') || link.hasAttribute('data-doc-viewer')) return;

            let url;
            try {
                url = new URL(link.href, window.location.origin);
            } catch {
                return;
            }

            if (url.origin !== window.location.origin) return;
            if (url.searchParams.has('export')) return;
            if (url.pathname !== '/archive' && url.pathname !== '/archive/compliance') return;

            e.preventDefault();
            window.navigateArchiveWorkspace(url.toString(), true);
        });

        document.addEventListener('submit', function (e) {
            const form = e.target;
            if (!(form instanceof HTMLFormElement)) return;
            if (!form.closest('#archive-workspace')) return;
            if ((form.getAttribute('method') || 'GET').toUpperCase() !== 'GET') return;

            let actionUrl;
            try {
                actionUrl = new URL(form.getAttribute('action') || window.location.href, window.location.origin);
            } catch {
                return;
            }
            if (actionUrl.origin !== window.location.origin) return;
            if (actionUrl.pathname !== '/archive' && actionUrl.pathname !== '/archive/compliance') return;

            e.preventDefault();
            const params = new URLSearchParams(new FormData(form));
            actionUrl.search = params.toString();
            window.navigateArchiveWorkspace(actionUrl.toString(), true);
        });

        window.addEventListener('popstate', function (e) {
            if (window.pjaxNavigate) return;
            const workspace = document.getElementById('archive-workspace');
            if (!workspace) return;
            window.navigateArchiveWorkspace(window.location.href, false);
        });
    }
</script>
