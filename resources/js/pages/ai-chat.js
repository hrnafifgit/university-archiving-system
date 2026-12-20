import { escapeHtml, formatText } from '../modules/ai-chat/formatters';
import { appendMessageExtras, createThinkingBlock } from '../modules/ai-chat/renderers';

(function () {
    const container = document.getElementById('ai-chat-container');
    const scrollBox = document.getElementById('ai-chat-scroll');
    const questionRail = document.getElementById('ai-question-minimap');
    const emptyState = document.getElementById('ai-empty-state');
    const form = document.getElementById('ai-page-form');
    const input = document.getElementById('ai-page-input');
    const sendBtn = document.getElementById('ai-page-send');
    const stopBtn = document.getElementById('ai-page-stop');
    const modelSelect = document.getElementById('ai-page-model');
    const newChatBtn = document.getElementById('ai-new-chat-btn');
    const headerNewBtn = document.getElementById('ai-header-new-btn');
    const mobileNewBtn = document.getElementById('ai-mobile-new-btn');
    const historyList = document.getElementById('ai-history-list');
    const sidebarSearch = document.getElementById('ai-sidebar-search');
    const statusDot = document.getElementById('ai-page-status-dot');
    const statusText = document.getElementById('ai-page-status-text');

    const imageBtn = document.getElementById('ai-image-btn');
    const imageInput = document.getElementById('ai-image-input');
    const imagePreview = document.getElementById('ai-image-preview');
    const imageThumb = document.getElementById('ai-image-thumb');
    const imageNameEl = document.getElementById('ai-image-name');
    const imageClearBtn = document.getElementById('ai-image-clear');

    const sidebar = document.getElementById('ai-sidebar');
    const sidebarToggle = document.getElementById('ai-sidebar-toggle');
    const sidebarCloseBtn = document.getElementById('ai-sidebar-close-btn');
    const mobileBackdrop = document.getElementById('ai-mobile-backdrop');

    if (!container || !form) return;

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const shellEl = document.getElementById('chatgpt-shell');
    const statusUrl = shellEl?.dataset?.statusUrl || '/ai-assistant/status';
    const tasksUrl = shellEl?.dataset?.tasksUrl || '/ai-assistant/tasks';
    const taskStatusBaseUrl = shellEl?.dataset?.taskStatusBaseUrl || '/ai-assistant/tasks';
    const cancelUrl = shellEl?.dataset?.cancelUrl || '/ai-assistant/cancel';

    let sessions = [];
    let activeSessionId = null;
    let busy = false;
    let activeAbortController = null;
    let attachedImageFile = null;
    let sidebarQuery = '';

    async function loadServerSessions() {
        try {
            const res = await fetch('/ai-assistant/sessions', { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            if (data && data.ok && Array.isArray(data.sessions)) {
                sessions = data.sessions.map((s) => ({
                    id: s.session_id,
                    title: s.title || 'محادثة جديدة',
                    messages: [],
                    loaded: false,
                }));
                renderSidebarHistory();
            }
        } catch {}
    }

    async function loadServerSessionMessages(sessionId) {
        const target = sessions.find((s) => String(s.id) === String(sessionId));
        if (!target || target.loaded) return;
        try {
            const res = await fetch(`/ai-assistant/sessions/${encodeURIComponent(sessionId)}`, {
                headers: { 'Accept': 'application/json' },
            });
            const data = await res.json();
            if (data && data.ok && data.session && Array.isArray(data.session.messages)) {
                let lastUserQuestion = '';
                target.messages = data.session.messages.map((m) => {
                    if (m.role === 'user') lastUserQuestion = String(m.content || '');
                    return {
                        role: m.role,
                        question: m.role === 'assistant' ? lastUserQuestion : '',
                        content: m.content,
                        ...(m.metadata || {}),
                    };
                });
                target.loaded = true;
            }
        } catch {}
    }

    function activeModel() {
        const val = modelSelect?.value;
        return val === 'qwen3:1.7b' ? val : 'qwen3:1.7b';
    }

    function isMobile() {
        return window.innerWidth < 768;
    }

    function syncHeaderToggleVisibility() {
        if (!sidebarToggle || !sidebar) return;
        if (isMobile()) {
            sidebarToggle.style.display = 'inline-flex';
        } else {
            sidebarToggle.style.display = sidebar.classList.contains('is-hidden') ? 'inline-flex' : 'none';
        }
    }

    function openSidebar() {
        if (!sidebar) return;
        if (isMobile()) {
            sidebar.classList.add('is-open-mobile');
            mobileBackdrop?.classList.add('is-open');
        } else {
            sidebar.classList.remove('is-hidden');
        }
        syncHeaderToggleVisibility();
    }

    function closeSidebar() {
        if (!sidebar) return;
        if (isMobile()) {
            sidebar.classList.remove('is-open-mobile');
            mobileBackdrop?.classList.remove('is-open');
        } else {
            sidebar.classList.add('is-hidden');
        }
        syncHeaderToggleVisibility();
    }

    sidebarToggle?.addEventListener('click', openSidebar);
    sidebarCloseBtn?.addEventListener('click', closeSidebar);
    mobileBackdrop?.addEventListener('click', closeSidebar);
    window.addEventListener('resize', syncHeaderToggleVisibility);
    syncHeaderToggleVisibility();

    async function checkStatus() {
        try {
            const res = await fetch(statusUrl, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            if (data.ok) {
                statusDot.className = 'inline-block h-2 w-2 rounded-full bg-emerald-400';
                statusText.textContent = 'متصل محلياً';
            } else {
                statusDot.className = 'inline-block h-2 w-2 rounded-full bg-rose-500';
                statusText.textContent = 'غير متصل';
            }
        } catch {
            statusDot.className = 'inline-block h-2 w-2 rounded-full bg-rose-500';
            statusText.textContent = 'غير متصل';
        }
    }

    function updateActiveQuestionDot() {
        if (!questionRail || !scrollBox) return;
        const userRows = Array.from(container.querySelectorAll('.gpt-user-row'));
        const dots = Array.from(questionRail.querySelectorAll('.gpt-question-dot'));
        if (!userRows.length || !dots.length) return;
        const viewTop = scrollBox.scrollTop + scrollBox.clientHeight * 0.35;
        let activeIdx = 0;
        userRows.forEach((row, idx) => {
            if (row.offsetTop <= viewTop) activeIdx = idx;
        });
        dots.forEach((dot, idx) => {
            dot.classList.toggle('is-active', idx === activeIdx);
        });
    }

    function refreshQuestionRail() {
        if (!questionRail) return;
        const userRows = Array.from(container.querySelectorAll('.gpt-user-row'));
        questionRail.innerHTML = '';
        if (userRows.length < 2) {
            questionRail.classList.add('hidden');
            return;
        }
        questionRail.classList.remove('hidden');
        userRows.forEach((row, idx) => {
            const bubbleText = String(row.querySelector('.gpt-user-bubble')?.textContent || '').trim().replace(/\s+/g, ' ');
            const preview = `${idx + 1}. ${bubbleText.slice(0, 52)}${bubbleText.length > 52 ? '…' : ''}`;
            const dot = document.createElement('button');
            dot.type = 'button';
            dot.className = 'gpt-question-dot';
            dot.setAttribute('data-preview', preview);
            dot.setAttribute('aria-label', `الانتقال إلى السؤال ${idx + 1}`);
            dot.addEventListener('click', () => {
                row.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
            questionRail.appendChild(dot);
        });
        updateActiveQuestionDot();
    }

    scrollBox?.addEventListener('scroll', updateActiveQuestionDot, { passive: true });

    function rerunSessionFromIndex(msgIdx, newContent) {
        if (busy) return;
        const session = sessions.find((s) => String(s.id) === String(activeSessionId));
        if (!session) return;
        session.messages = (session.messages || []).slice(0, msgIdx);
        container.innerHTML = '';
        if (emptyState) container.appendChild(emptyState);
        session.messages.forEach((m) => renderMessageNode(m));
        refreshQuestionRail();
        submitQuestion(newContent, false);
    }

    function renderMessageNode(msg) {
        if (emptyState) emptyState.classList.add('hidden');
        const row = document.createElement('div');

        if (msg.role === 'user') {
            row.className = 'gpt-user-row';
            const bubble = document.createElement('div');
            bubble.className = 'gpt-user-bubble';
            if (msg.image_name) {
                const pill = document.createElement('div');
                pill.className = 'mb-1.5 inline-flex items-center gap-1.5 rounded-lg border border-[#454545] bg-[#242424] px-2 py-0.5 text-compact text-teal-300';
                pill.innerHTML = `<i class="fa-regular fa-image"></i><span>${escapeHtml(msg.image_name)}</span>`;
                bubble.appendChild(pill);
                const br = document.createElement('div');
                br.textContent = msg.content || '';
                bubble.appendChild(br);
            } else {
                bubble.textContent = msg.content || '';
            }
            row.appendChild(bubble);

            // أزرار التعديل وإعادة الإرسال والنسخ على رسالة المستخدم
            const actions = document.createElement('div');
            actions.className = 'gpt-user-actions';

            const editBtn = document.createElement('button');
            editBtn.type = 'button';
            editBtn.className = 'gpt-user-action-btn';
            editBtn.innerHTML = '<i class="fa-regular fa-pen-to-square"></i><span>تعديل</span>';

            const resendBtn = document.createElement('button');
            resendBtn.type = 'button';
            resendBtn.className = 'gpt-user-action-btn';
            resendBtn.innerHTML = '<i class="fa-solid fa-rotate-right"></i><span>إعادة إرسال</span>';

            const copyUserBtn = document.createElement('button');
            copyUserBtn.type = 'button';
            copyUserBtn.className = 'gpt-user-action-btn';
            copyUserBtn.innerHTML = '<i class="fa-regular fa-copy"></i><span>نسخ</span>';

            copyUserBtn.addEventListener('click', () => {
                navigator.clipboard?.writeText(msg.content || '');
                copyUserBtn.innerHTML = '<i class="fa-solid fa-check text-emerald-400"></i><span>تم النسخ</span>';
                setTimeout(() => {
                    copyUserBtn.innerHTML = '<i class="fa-regular fa-copy"></i><span>نسخ</span>';
                }, 1400);
            });

            resendBtn.addEventListener('click', () => {
                if (busy) return;
                const session = sessions.find((s) => String(s.id) === String(activeSessionId));
                const idx = session ? session.messages.indexOf(msg) : -1;
                if (idx >= 0) {
                    rerunSessionFromIndex(idx, msg.content || '');
                } else {
                    submitQuestion(msg.content || '', true);
                }
            });

            editBtn.addEventListener('click', () => {
                if (busy) return;
                const editWrap = document.createElement('div');
                editWrap.className = 'w-full max-w-[85%] rounded-2xl border border-[#4a4a4a] bg-[#2a2a2a] p-3';
                const ta = document.createElement('textarea');
                ta.rows = 3;
                ta.value = msg.content || '';
                ta.className = 'w-full resize-y bg-transparent text-sm text-white focus:outline-none';
                const btnRow = document.createElement('div');
                btnRow.className = 'mt-2 flex items-center justify-end gap-2';
                const cancelEdit = document.createElement('button');
                cancelEdit.type = 'button';
                cancelEdit.className = 'rounded-lg px-3 py-1 text-xs text-[#a3a3a3] hover:text-white cursor-pointer';
                cancelEdit.textContent = 'إلغاء';
                const saveEdit = document.createElement('button');
                saveEdit.type = 'button';
                saveEdit.className = 'rounded-lg bg-white px-3 py-1 text-xs font-bold text-[#171717] hover:opacity-90 cursor-pointer';
                saveEdit.textContent = 'حفظ وإرسال';

                btnRow.appendChild(cancelEdit);
                btnRow.appendChild(saveEdit);
                editWrap.appendChild(ta);
                editWrap.appendChild(btnRow);

                bubble.replaceWith(editWrap);
                actions.classList.add('hidden');
                ta.focus();

                cancelEdit.addEventListener('click', () => {
                    editWrap.replaceWith(bubble);
                    actions.classList.remove('hidden');
                });
                saveEdit.addEventListener('click', () => {
                    const updated = ta.value.trim();
                    if (!updated) return;
                    const session = sessions.find((s) => String(s.id) === String(activeSessionId));
                    const idx = session ? session.messages.indexOf(msg) : -1;
                    if (idx >= 0) {
                        rerunSessionFromIndex(idx, updated);
                    } else {
                        submitQuestion(updated, false);
                    }
                });
            });

            actions.appendChild(editBtn);
            actions.appendChild(resendBtn);
            actions.appendChild(copyUserBtn);
            row.appendChild(actions);
        } else {
            row.className = 'gpt-assistant-row';

            const avatar = document.createElement('div');
            avatar.className = 'mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full border border-[#383838] bg-[#2a2a2a] text-emerald-400';
            avatar.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" /></svg>`;
            row.appendChild(avatar);

            const bodyWrap = document.createElement('div');
            bodyWrap.className = 'min-w-0 flex-1 text-md text-[#ececec]';

            if (msg.isLoading) {
                bodyWrap.innerHTML = `
                    <div class="flex items-center gap-2.5 py-2 text-xs text-[#9b9b9b]">
                        <span class="gpt-dot"></span>
                        <span class="gpt-dot"></span>
                        <span class="gpt-dot"></span>
                        <span class="gpt-loading-stage text-compact text-[#9b9b9b]">بدء التحليل...</span>
                    </div>`;
            } else {
                if (msg.thinking && String(msg.thinking).trim().length > 0) {
                    const tb = createThinkingBlock(String(msg.thinking), false, false, msg.thinking_sec || null, msg.model_used || '');
                    bodyWrap.appendChild(tb.card);
                }
                const textDiv = document.createElement('div');
                textDiv.className = 'gpt-markdown';
                textDiv.innerHTML = formatText(msg.content || '');
                bodyWrap.appendChild(textDiv);
                appendMessageExtras(bodyWrap, msg, msg.content || '');
            }

            row.appendChild(bodyWrap);
        }

        container.appendChild(row);
        if (msg.role === 'user') refreshQuestionRail();
        scrollBox.scrollTop = scrollBox.scrollHeight;
        return row;
    }

    function renameSession(id, titleSpan, e) {
        e.stopPropagation();
        const session = sessions.find((s) => String(s.id) === String(id));
        if (!session) return;
        const inp = document.createElement('input');
        inp.type = 'text';
        inp.value = session.title || '';
        inp.className = 'w-full rounded bg-[#181818] px-1.5 py-0.5 text-xs text-white border border-[#4a4a4a] focus:outline-none';
        inp.addEventListener('click', (ev) => ev.stopPropagation());
        const commit = () => {
            const next = inp.value.trim();
            if (next) {
                session.title = next.slice(0, 60);
                fetch(`/ai-assistant/sessions/${encodeURIComponent(session.id)}`, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({ title: session.title }),
                }).catch(() => {});
            }
            renderSidebarHistory();
        };
        inp.addEventListener('keydown', (ev) => {
            if (ev.key === 'Enter') commit();
            else if (ev.key === 'Escape') renderSidebarHistory();
        });
        inp.addEventListener('blur', commit);
        titleSpan.replaceWith(inp);
        inp.focus();
        inp.select();
    }

    function deleteSession(id, e) {
        e.stopPropagation();
        sessions = sessions.filter((s) => String(s.id) !== String(id));
        if (!String(id).startsWith('s_')) {
            fetch(`/ai-assistant/sessions/${encodeURIComponent(id)}`, {
                method: 'DELETE',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
            }).catch(() => {});
        }
        if (String(activeSessionId) === String(id)) {
            startNewChat();
        } else {
            renderSidebarHistory();
        }
    }

    function renderSidebarHistory() {
        if (!historyList) return;
        historyList.innerHTML = '';
        const q = sidebarQuery.trim().toLowerCase();

        const filtered = q
            ? sessions.filter((s) => {
                if ((s.title || '').toLowerCase().includes(q)) return true;
                return Array.isArray(s.messages) && s.messages.some((m) => String(m.content || '').toLowerCase().includes(q));
            })
            : sessions;

        filtered.forEach((s) => {
            const itemWrap = document.createElement('div');
            itemWrap.className = `gpt-history-item group ${String(s.id) === String(activeSessionId) ? 'is-active' : ''}`;

            const titleSpan = document.createElement('span');
            titleSpan.className = 'truncate flex-1 text-right';
            titleSpan.textContent = s.title || 'محادثة جديدة';

            const actionsWrap = document.createElement('div');
            actionsWrap.className = 'flex items-center gap-0.5 shrink-0';

            const renameBtn = document.createElement('button');
            renameBtn.type = 'button';
            renameBtn.title = 'إعادة تسمية';
            renameBtn.className = 'text-[#9b9b9b] hover:text-white hover:bg-[#383838] p-1 rounded transition cursor-pointer';
            renameBtn.innerHTML = '<i class="fa-solid fa-pen text-2xs"></i>';
            renameBtn.addEventListener('click', (e) => renameSession(s.id, titleSpan, e));

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.title = 'حذف';
            delBtn.className = 'text-[#9b9b9b] hover:text-rose-400 hover:bg-[#383838] p-1 rounded transition cursor-pointer';
            delBtn.innerHTML = '<i class="fa-solid fa-trash-can text-compact"></i>';
            delBtn.addEventListener('click', (e) => deleteSession(s.id, e));

            actionsWrap.appendChild(renameBtn);
            actionsWrap.appendChild(delBtn);

            itemWrap.appendChild(titleSpan);
            itemWrap.appendChild(actionsWrap);
            itemWrap.addEventListener('click', () => {
                loadSession(s.id);
                if (isMobile()) closeSidebar();
            });
            historyList.appendChild(itemWrap);
        });
    }

    async function loadSession(id) {
        activeSessionId = id;
        renderSidebarHistory();
        const session = sessions.find((s) => String(s.id) === String(id));
        if (session && !session.loaded) {
            await loadServerSessionMessages(id);
            if (String(activeSessionId) !== String(id)) return;
        }
        container.innerHTML = '';
        if (emptyState) container.appendChild(emptyState);
        if (session && Array.isArray(session.messages) && session.messages.length > 0) {
            if (emptyState) {
                emptyState.classList.add('hidden');
                emptyState.style.display = 'none';
            }
            session.messages.forEach((msg) => {
                try {
                    renderMessageNode(msg);
                } catch (err) {
                    console.warn('Failed to render saved message:', err);
                }
            });
            const lastMsg = session.messages[session.messages.length - 1];
            if (lastMsg && lastMsg.role === 'user' && lastMsg.content) {
                renderRetryNode(lastMsg.content);
            }
            requestAnimationFrame(() => {
                scrollBox.scrollTop = scrollBox.scrollHeight;
            });
        } else if (emptyState) {
            emptyState.classList.remove('hidden');
            emptyState.style.display = '';
        }
        renderSidebarHistory();
    }

    function startNewChat() {
        activeSessionId = null;
        container.innerHTML = '';
        if (emptyState) {
            emptyState.classList.remove('hidden');
            emptyState.style.display = '';
            container.appendChild(emptyState);
        }
        renderSidebarHistory();
        if (isMobile()) closeSidebar();
        input.focus();
    }

    function updateSendState() {
        sendBtn.disabled = busy || (input.value.trim().length === 0 && !attachedImageFile);
        if (busy) {
            sendBtn.classList.add('hidden');
            stopBtn?.classList.remove('hidden');
            stopBtn?.classList.add('inline-flex');
        } else {
            sendBtn.classList.remove('hidden');
            stopBtn?.classList.add('hidden');
            stopBtn?.classList.remove('inline-flex');
        }
    }

    function cancelActiveGeneration() {
        if (!busy) return;
        if (activeAbortController) {
            activeAbortController.abort();
            activeAbortController = null;
        }
        try {
            fetch(cancelUrl, {
                method: 'POST',
                keepalive: true,
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: '{}',
            });
        } catch {}
    }

    function renderRetryNode(question, errorMsg = '') {
        container.querySelectorAll('.gpt-retry-row').forEach((el) => el.remove());
        if (emptyState) {
            emptyState.classList.add('hidden');
            emptyState.style.display = 'none';
        }
        const row = document.createElement('div');
        row.className = 'gpt-assistant-row gpt-retry-row items-center';

        const avatar = document.createElement('div');
        avatar.className = 'flex h-7 w-7 shrink-0 items-center justify-center rounded-full border border-rose-500/35 bg-[#2a1f22] text-rose-400';
        avatar.innerHTML = '<i class="fa-solid fa-triangle-exclamation text-xs"></i>';
        row.appendChild(avatar);

        const wrap = document.createElement('div');
        wrap.className = 'flex flex-wrap items-center gap-3 text-xs text-[#d4d4d4]';
        const txt = document.createElement('span');
        txt.textContent = errorMsg || 'تعذر الاتصال بخدمة الذكاء الاصطناعي حالياً. تأكد من تشغيل الخدمة ثم أعد المحاولة.';
        wrap.appendChild(txt);

        const retryBtn = document.createElement('button');
        retryBtn.type = 'button';
        retryBtn.className = 'inline-flex items-center gap-1.5 rounded-lg border border-[#3c3c3c] bg-[#2a2a2a] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#383838] cursor-pointer';
        retryBtn.innerHTML = '<i class="fa-solid fa-rotate-right text-xs"></i><span>إعادة المحاولة</span>';
        retryBtn.addEventListener('click', () => {
            if (busy) return;
            row.remove();
            submitQuestion(question, true);
        });

        wrap.appendChild(retryBtn);
        row.appendChild(wrap);
        container.appendChild(row);
        scrollBox.scrollTop = scrollBox.scrollHeight;
        return row;
    }

    function clearAttachedImage() {
        attachedImageFile = null;
        if (imageInput) imageInput.value = '';
        if (imagePreview) imagePreview.classList.add('hidden');
        if (imageThumb) imageThumb.src = '';
        if (imageNameEl) imageNameEl.textContent = '';
        updateSendState();
    }

    async function submitQuestion(text, isRetry = false) {
        const imageFile = !isRetry ? attachedImageFile : null;
        const rawText = String(text || '').trim();
        const question = rawText || (imageFile ? 'استخرج البيانات الرسمية من صورة هذه الوثيقة بدقة.' : '');
        if ((!question && !imageFile) || busy) return;

        busy = true;
        activeAbortController = new AbortController();
        if (!isRetry) {
            input.value = '';
            input.style.height = 'auto';
            clearAttachedImage();
        }
        updateSendState();

        if (!activeSessionId) {
            activeSessionId = 's_' + Date.now();
            sessions.unshift({ id: activeSessionId, title: question.slice(0, 42), messages: [], loaded: true });
        }
        const session = sessions.find((s) => String(s.id) === String(activeSessionId));

        const sourceMsgs = isRetry ? (session.messages || []).slice(0, -1) : (session.messages || []);
        const historyPayload = sourceMsgs
            .filter((m) => (m.role === 'user' || m.role === 'assistant') && String(m.content || '').trim().length > 0)
            .slice(-8)
            .map((m) => ({
                role: m.role,
                content: String(m.content).slice(0, 3900),
            }));

        const lastLocalMsg = session.messages[session.messages.length - 1];
        const duplicateLocalUser = isRetry && lastLocalMsg && lastLocalMsg.role === 'user' && lastLocalMsg.content === question;
        if (!isRetry && !duplicateLocalUser) {
            const userMsg = {
                role: 'user',
                content: question,
                ...(imageFile ? { image_name: imageFile.name } : {}),
            };
            session.messages.push(userMsg);
            renderSidebarHistory();
            renderMessageNode(userMsg);
        }

        const liveRow = document.createElement('div');
        liveRow.className = 'gpt-assistant-row';

        const liveAvatar = document.createElement('div');
        liveAvatar.className = 'mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full border border-[#383838] bg-[#2a2a2a] text-emerald-400';
        liveAvatar.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" /></svg>`;
        liveRow.appendChild(liveAvatar);

        const liveBody = document.createElement('div');
        liveBody.className = 'min-w-0 flex-1 text-md text-[#ececec]';

        const stageRow = document.createElement('div');
        stageRow.className = 'flex items-center gap-2.5 py-1.5 text-xs text-[#9b9b9b]';
        stageRow.innerHTML = `
            <span class="gpt-dot"></span>
            <span class="gpt-dot"></span>
            <span class="gpt-dot"></span>
            <span class="gpt-loading-stage text-compact text-[#9b9b9b]">بدء التحليل...</span>`;
        const stageEl = stageRow.querySelector('.gpt-loading-stage');

        const thinkingBlock = createThinkingBlock('', true, true, null);
        thinkingBlock.card.classList.add('hidden');

        const liveTextDiv = document.createElement('div');
        liveTextDiv.className = 'gpt-markdown hidden';

        liveBody.appendChild(stageRow);
        liveBody.appendChild(thinkingBlock.card);
        liveBody.appendChild(liveTextDiv);
        liveRow.appendChild(liveBody);
        container.appendChild(liveRow);
        scrollBox.scrollTop = scrollBox.scrollHeight;

        let targetThinking = '';
        let shownThinkingLen = 0;
        let targetReply = '';
        let shownReplyLen = 0;
        let thinkStartAt = null;
        let thinkEndAt = null;
        let thinkDoneMarked = false;
        let autoScroll = true;

        const onLiveScroll = () => {
            const distFromBottom = scrollBox.scrollHeight - scrollBox.scrollTop - scrollBox.clientHeight;
            autoScroll = distFromBottom <= 48;
        };
        scrollBox.addEventListener('scroll', onLiveScroll, { passive: true });

        // تدفق سلس بسرعة قراءة ثابتة دون قفز مفاجئ أو مؤشر كتابة مزعج
        const drainTimer = setInterval(() => {
            let updated = false;
            if (shownThinkingLen < targetThinking.length) {
                thinkingBlock.card.classList.remove('hidden');
                const backlogT = targetThinking.length - shownThinkingLen;
                const stepT = Math.min(28, Math.max(4, Math.ceil(backlogT / 10)));
                shownThinkingLen = Math.min(targetThinking.length, shownThinkingLen + stepT);
                thinkingBlock.setText(targetThinking.slice(0, shownThinkingLen));
                updated = true;
            }
            if (shownReplyLen < targetReply.length) {
                if (!thinkDoneMarked && targetThinking.length > 0) {
                    thinkDoneMarked = true;
                    thinkEndAt = thinkEndAt || performance.now();
                    const sec = thinkStartAt ? Math.max(1, Math.round((thinkEndAt - thinkStartAt) / 1000)) : null;
                    thinkingBlock.setStreaming(false, sec);
                }
                stageRow.classList.add('hidden');
                liveTextDiv.classList.remove('hidden');
                const backlogR = targetReply.length - shownReplyLen;
                const stepR = Math.min(48, Math.max(14, Math.ceil(backlogR / 18)));
                shownReplyLen = Math.min(targetReply.length, shownReplyLen + stepR);
                liveTextDiv.innerHTML = formatText(targetReply.slice(0, shownReplyLen));
                updated = true;
            }
            if (updated && autoScroll) {
                scrollBox.scrollTop = scrollBox.scrollHeight;
            }
        }, 24);

        const stopLiveDrain = () => {
            clearInterval(drainTimer);
            scrollBox.removeEventListener('scroll', onLiveScroll);
        };

        const finalizeInterruptedLiveRow = () => {
            stopLiveDrain();
            stageRow.remove();
            if (shownThinkingLen === 0 && shownReplyLen === 0) {
                liveRow.remove();
                renderRetryNode(question);
                return;
            }
            const sec = thinkStartAt ? Math.max(1, Math.round(((thinkEndAt || performance.now()) - thinkStartAt) / 1000)) : null;
            if (shownThinkingLen > 0) thinkingBlock.setStreaming(false, sec);
            if (shownReplyLen > 0) liveTextDiv.innerHTML = formatText(targetReply.slice(0, shownReplyLen));
        };

        try {
            let fetchOpts;
            const threadPayloadId = String(session.id).startsWith('s_') ? '' : String(session.id);
            if (imageFile) {
                const fd = new FormData();
                fd.append('message', question);
                fd.append('model', activeModel());
                if (threadPayloadId) fd.append('session_id', threadPayloadId);
                if (isRetry) fd.append('is_retry', '1');
                historyPayload.forEach((h, idx) => {
                    fd.append(`history[${idx}][role]`, h.role);
                    fd.append(`history[${idx}][content]`, h.content);
                });
                fd.append('image', imageFile);
                fetchOpts = {
                    method: 'POST',
                    signal: activeAbortController.signal,
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: fd,
                };
            } else {
                fetchOpts = {
                    method: 'POST',
                    signal: activeAbortController.signal,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({
                        message: question,
                        history: historyPayload,
                        ...(threadPayloadId ? { session_id: threadPayloadId } : {}),
                        is_retry: isRetry,
                        model: activeModel(),
                    }),
                };
            }

            const startRes = await fetch(tasksUrl, fetchOpts);
            const startData = await startRes.json().catch(() => ({}));

            if (startData.session_id && session && String(session.id) !== String(startData.session_id)) {
                session.id = startData.session_id;
                session.loaded = true;
                activeSessionId = startData.session_id;
                renderSidebarHistory();
            }

            if (!startRes.ok || !startData.ok || !startData.task_id) {
                stopLiveDrain();
                liveRow.remove();
                renderRetryNode(question, startData.error || '');
                return;
            }

            const taskId = startData.task_id;
            if (stageEl && startData.stage) stageEl.textContent = startData.stage;

            let data = null;
            let lastRtPushAt = 0;

            const applyTaskPayload = (payload) => {
                if (!payload || typeof payload !== 'object') return false;
                if (stageEl && payload.stage) stageEl.textContent = payload.stage;

                if (typeof payload.thinking === 'string' && payload.thinking.length > 0) {
                    if (!thinkStartAt) thinkStartAt = performance.now();
                    if (!payload.thinking.startsWith(targetThinking.slice(0, shownThinkingLen))) {
                        shownThinkingLen = 0;
                    }
                    targetThinking = payload.thinking;
                }

                if (typeof payload.partial_reply === 'string') {
                    if (!payload.partial_reply.startsWith(targetReply.slice(0, shownReplyLen))) {
                        shownReplyLen = 0;
                    }
                    if (payload.partial_reply.length > 0 && !thinkEndAt && thinkStartAt) {
                        thinkEndAt = performance.now();
                    }
                    targetReply = payload.partial_reply;
                }

                if (payload.status === 'done' && payload.result) {
                    data = payload.result;
                    return 'done';
                }
                if (payload.status === 'error' || payload.status === 'cancelled' || payload.ok === false) {
                    return 'error';
                }
                return 'running';
            };

            let wsTerminalState = null;
            let wakeWaiter = null;
            const onAiRtTask = (ev) => {
                const d = ev?.detail;
                if (!d || String(d.task_id || '') !== String(taskId)) return;
                lastRtPushAt = Date.now();
                const state = applyTaskPayload(d);
                if (state === 'done' || state === 'error') {
                    wsTerminalState = state;
                }
                if (wakeWaiter) {
                    const fn = wakeWaiter;
                    wakeWaiter = null;
                    fn();
                }
            };
            document.addEventListener('uas:rt:ai-task', onAiRtTask);

            try {
                while (busy && activeAbortController && !activeAbortController.signal.aborted) {
                    if (wsTerminalState === 'done') break;
                    if (wsTerminalState === 'error') {
                        stopLiveDrain();
                        liveRow.remove();
                        renderRetryNode(question);
                        return;
                    }

                    const rtConnected = Boolean(window.UasRealtime?.isConnected?.());
                    const waitMs = rtConnected && (lastRtPushAt === 0 || Date.now() - lastRtPushAt < 1800) ? 900 : 250;

                    await new Promise((resolve) => {
                        let done = false;
                        const timer = setTimeout(() => {
                            if (done) return;
                            done = true;
                            wakeWaiter = null;
                            resolve();
                        }, waitMs);
                        wakeWaiter = () => {
                            if (done) return;
                            done = true;
                            clearTimeout(timer);
                            resolve();
                        };
                    });

                    if (!busy || !activeAbortController || activeAbortController.signal.aborted) break;
                    if (wsTerminalState === 'done') break;
                    if (wsTerminalState === 'error') {
                        stopLiveDrain();
                        liveRow.remove();
                        renderRetryNode(question);
                        return;
                    }

                    if (rtConnected && lastRtPushAt > 0 && Date.now() - lastRtPushAt < 1200) {
                        continue;
                    }

                    const pollRes = await fetch(`${taskStatusBaseUrl}/${taskId}`, {
                        signal: activeAbortController.signal,
                        headers: { 'Accept': 'application/json' },
                    });
                    const pollData = await pollRes.json();
                    const state = applyTaskPayload(pollData);
                    if (state === 'done') break;
                    if (state === 'error') {
                        stopLiveDrain();
                        liveRow.remove();
                        renderRetryNode(question);
                        return;
                    }
                }
            } finally {
                document.removeEventListener('uas:rt:ai-task', onAiRtTask);
                wakeWaiter = null;
            }

            if (data) {
                const finalThinking = String(data.thinking || targetThinking || '').trim();
                const finalReply = String(data.reply || targetReply || '');
                targetThinking = finalThinking;
                targetReply = finalReply;

                if (finalThinking && !thinkStartAt) thinkStartAt = performance.now();
                const thinkingSec = thinkStartAt
                    ? Math.max(1, Math.round(((thinkEndAt || performance.now()) - thinkStartAt) / 1000))
                    : null;

                // انتظار العرض التدريجي السلس (دون ظهور مفاجئ لنتائج الأدوات)
                const drainDeadline = performance.now() + 2600;
                while ((shownThinkingLen < targetThinking.length || shownReplyLen < targetReply.length) && performance.now() < drainDeadline) {
                    if (activeAbortController?.signal?.aborted) break;
                    await new Promise((resolve) => setTimeout(resolve, 25));
                }

                stopLiveDrain();
                stageRow.remove();

                if (finalThinking) {
                    thinkingBlock.card.classList.remove('hidden');
                    thinkingBlock.setText(finalThinking);
                    if (data.model_used) thinkingBlock.setModel(data.model_used);
                    thinkingBlock.setStreaming(false, thinkingSec);
                } else {
                    thinkingBlock.card.remove();
                }

                liveTextDiv.classList.remove('hidden');
                liveTextDiv.innerHTML = formatText(finalReply);

                const aiMsg = {
                    role: 'assistant',
                    question: question,
                    content: finalReply,
                    thinking: finalThinking,
                    thinking_sec: thinkingSec,
                    domain: data.domain || '',
                    confidence: data.confidence,
                    verification_status: data.verification_status || '',
                    citations: data.citations || [],
                    images: data.images || [],
                    correlation_id: data.correlation_id || '',
                    kpis: data.kpis || [],
                    timelines: data.timelines || [],
                    tables: data.tables || [],
                    charts: data.charts || [],
                    tools_used: data.tools_used || [],
                    attachments: data.attachments || [],
                    duration_ms: data.duration_ms || 0,
                    model_used: data.model_used || '',
                };
                session.messages.push(aiMsg);
                renderSidebarHistory();
                appendMessageExtras(liveBody, aiMsg, finalReply);
                if (autoScroll) {
                    scrollBox.scrollTop = scrollBox.scrollHeight;
                }
            } else {
                finalizeInterruptedLiveRow();
            }
        } catch (err) {
            finalizeInterruptedLiveRow();
        } finally {
            activeAbortController = null;
            busy = false;
            updateSendState();
            input.focus();
        }
    }

    stopBtn?.addEventListener('click', cancelActiveGeneration);
    window.addEventListener('beforeunload', cancelActiveGeneration);
    window.addEventListener('pagehide', cancelActiveGeneration);

    imageBtn?.addEventListener('click', () => imageInput?.click());
    imageClearBtn?.addEventListener('click', clearAttachedImage);
    imageInput?.addEventListener('change', () => {
        const file = imageInput.files?.[0];
        if (!file) return;
        if (file.size > 20 * 1024 * 1024) {
            alert('حجم المرفق يتجاوز الحد الأقصى (20 ميجابايت).');
            clearAttachedImage();
            return;
        }
        if (!['image/png', 'image/jpeg', 'image/webp', 'application/pdf'].includes(file.type)) {
            alert('الملفات المدعومة هي الصور وملفات PDF فقط.');
            clearAttachedImage();
            return;
        }
        attachedImageFile = file;
        if (imageNameEl) imageNameEl.textContent = file.name;
        if (imagePreview) imagePreview.classList.remove('hidden');
        if (file.type === 'application/pdf') {
            if (imageThumb) imageThumb.src = '';
        } else {
            const reader = new FileReader();
            reader.onload = () => {
                if (imageThumb) imageThumb.src = String(reader.result || '');
            };
            reader.readAsDataURL(file);
        }
        updateSendState();
    });

    sidebarSearch?.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        sidebarQuery = sidebarSearch.value || '';
        renderSidebarHistory();
    });

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        submitQuestion(input.value);
    });

    input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            submitQuestion(input.value);
        }
    });

    input.addEventListener('input', () => {
        input.style.height = 'auto';
        input.style.height = Math.min(input.scrollHeight, 160) + 'px';
        updateSendState();
    });

    container.addEventListener('click', async (e) => {
        const card = e.target.closest('.gpt-prompt-card');
        if (card) {
            submitQuestion(card.getAttribute('data-q') || '');
            return;
        }
        const copyBtn = e.target.closest('.gpt-copy-code-btn');
        if (copyBtn) {
            try {
                await navigator.clipboard.writeText(decodeURIComponent(copyBtn.getAttribute('data-code') || ''));
                copyBtn.textContent = 'تم النسخ';
                setTimeout(() => { copyBtn.textContent = 'نسخ'; }, 1500);
            } catch {}
            return;
        }
        const svgBtn = e.target.closest('.gpt-download-svg-btn');
        if (svgBtn) {
            const cardEl = svgBtn.closest('.gpt-dark-surface');
            const svg = cardEl?.querySelector('svg');
            if (svg) {
                const xml = new XMLSerializer().serializeToString(svg);
                const blob = new Blob([xml], { type: 'image/svg+xml;charset=utf-8' });
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = 'uas_chart.svg';
                a.click();
                URL.revokeObjectURL(url);
            }
        }
    });

    newChatBtn?.addEventListener('click', startNewChat);
    headerNewBtn?.addEventListener('click', startNewChat);
    mobileNewBtn?.addEventListener('click', startNewChat);

    // دائماً افتح الواجهة على شاشة محادثة جديدة مع بقاء الجلسات السابقة في القائمة الجانبية
    updateSendState();
    startNewChat();
    loadServerSessions();
    checkStatus();
})();
