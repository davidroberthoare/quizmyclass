(() => {
    'use strict';

    const app = window.quizMyClassApp;
    const page = document.querySelector('[data-room-page]');
    if (!app || !page) {
        return;
    }

    const roomSlug = page.dataset.roomSlug;
    let currentFilter = 'all';
    // Moving only makes sense while every question is on screen.
    const reorderable = () => currentFilter === 'all' && !document.querySelector('[data-author-filter]')?.value;
    const csrfToken = page.dataset.roomCsrf;

    // ---- A student opening the quiz joins its class list (see public/rooms/join.php) ----
    if (page.hasAttribute('data-join') && roomSlug && csrfToken) {
        fetch('/rooms/join.php', {
            method: 'POST',
            credentials: 'same-origin',
            body: new URLSearchParams({ csrf_token: csrfToken, room_slug: roomSlug }),
        }).catch(() => {}); // Not worth interrupting the student; the next visit tries again.
    }

    // ---- Copy the room link ----
    const copyButton = page.querySelector('[data-copy-link]');
    if (copyButton) {
        copyButton.addEventListener('click', () => {
            const path = page.querySelector('#room-link').dataset.path;
            const url = window.location.origin + path;
            const done = () => app.toast.create({
                text: 'Link copied',
                closeTimeout: 2000,
                position: 'center',
            }).open();
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(url).then(done, () => app.dialog.alert(url, 'Copy this link'));
            } else {
                app.dialog.alert(url, 'Copy this link');
            }
        });
    }

    // ---- "Needs changes" sheet: a note is required, with quick phrases to build it ----
    const changesPopup = document.querySelector('#needs-changes');
    const askForChanges = (id) => {
        if (!changesPopup) {
            return;
        }
        changesPopup.querySelector('[name="question_id"]').value = id;
        changesPopup.querySelector('textarea').value = '';
        app.popup.open(changesPopup);
    };
    if (changesPopup) {
        const note = changesPopup.querySelector('textarea');
        changesPopup.querySelectorAll('[data-phrase]').forEach((chip) => {
            chip.addEventListener('click', () => {
                note.value = note.value.trim() === '' ? chip.dataset.phrase : `${note.value.trim()}. ${chip.dataset.phrase}`;
                note.focus();
            });
        });
    }

    // ---- Per-question review menu (owner) ----
    const moderateForm = document.querySelector('#moderate-form');
    const moveForm = document.querySelector('#move-form');
    const submitWith = (form, fields) => {
        Object.entries(fields).forEach(([name, value]) => {
            form.querySelector(`[name="${name}"]`).value = value;
        });
        form.submit();
    };

    document.querySelectorAll('[data-question-menu]').forEach((button) => {
        button.addEventListener('click', () => {
            if (!moderateForm || !moveForm) {
                return;
            }
            const id = button.dataset.questionId;
            const current = button.dataset.status;
            const setStatus = (status) => () => submitWith(moderateForm, { question_id: id, status });
            const move = (direction) => () => submitWith(moveForm, { question_id: id, direction });

            const statusButtons = [
                ['approved', 'Approve'],
                ['rejected', 'Needs changes…'],
                ['hidden', 'Hide from students'],
                ['draft', 'Return to draft'],
            ].filter(([status]) => status !== current).map(([status, text]) => ({
                text,
                color: status === 'rejected' ? 'red' : (status === 'approved' ? 'green' : undefined),
                onClick: status === 'rejected' ? () => askForChanges(id) : setStatus(status),
            }));

            const moveButtons = [];
            // Reordering only makes sense when the whole list is showing.
            const item = button.closest('li');
            if (reorderable() && item.previousElementSibling) {
                moveButtons.push({ text: 'Move up', onClick: move('up') });
            }
            if (reorderable() && item.nextElementSibling) {
                moveButtons.push({ text: 'Move down', onClick: move('down') });
            }

            // One group: F7 puts a large gap between groups, which looked broken around "Move".
            const buttons = [{ text: 'Review question', label: true }, ...statusButtons];
            if (moveButtons.length > 0) {
                buttons.push({ text: 'Order', label: true }, ...moveButtons);
            }
            const groups = [buttons, [{ text: 'Cancel', color: 'red' }]];

            app.actions.create({
                buttons: groups,
                convertToPopover: true,
                targetEl: button,
            }).open();
        });
    });

    // ---- Filters (owner) and keeping your place after an action ----
    const filterButtons = page.querySelectorAll('[data-filter]');
    const storeKey = `qmc:${roomSlug}`;
    const authorSelect = page.querySelector('[data-author-filter]');
    const applyFilter = (name) => {
        currentFilter = name;
        const author = authorSelect?.value || '';
        const items = [...page.querySelectorAll('.question-list li[data-question-id]')];
        const byAuthor = items.filter((item) => author === '' || item.dataset.authorId === author);
        let shown = 0;
        items.forEach((item) => {
            const visible = byAuthor.includes(item) && (name === 'all' || item.dataset.status === name);
            item.hidden = !visible;
            shown += visible ? 1 : 0;
        });
        // The status counts describe the chosen writer's questions.
        filterButtons.forEach((button) => {
            const key = button.dataset.filter;
            const count = button.querySelector('[data-filter-count]');
            if (count) {
                count.textContent = byAuthor.filter((item) => key === 'all' || item.dataset.status === key).length;
            }
        });
        filterButtons.forEach((button) => {
            const active = button.dataset.filter === name;
            button.classList.toggle('button-fill', active);
            button.classList.toggle('button-tonal', !active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        const empty = page.querySelector('[data-filter-empty]');
        if (empty) {
            empty.hidden = filterButtons.length === 0 || shown > 0;
        }
        const list = document.querySelector('[data-question-sortable]');
        if (list) {
            if (name === 'all' && author === '') {
                app.sortable.enable(list);
            } else {
                app.sortable.disable(list);
            }
        }
        sessionStorage.setItem(`${storeKey}:filter`, name);
        sessionStorage.setItem(`${storeKey}:author`, author);
    };
    if (authorSelect) {
        const stored = sessionStorage.getItem(`${storeKey}:author`);
        // A writer whose last question was deleted is no longer listed.
        if ([...authorSelect.options].some((option) => option.value === stored)) {
            authorSelect.value = stored;
        }
        authorSelect.addEventListener('change', () => applyFilter(currentFilter));
    }
    filterButtons.forEach((button) => {
        button.addEventListener('click', () => applyFilter(button.dataset.filter));
    });
    applyFilter(filterButtons.length > 0 ? sessionStorage.getItem(`${storeKey}:filter`) || 'all' : 'all');

    const scroller = page.closest('.page-content');
    const remember = () => sessionStorage.setItem(`${storeKey}:scroll`, String(scroller.scrollTop));
    // form.submit() fires no submit event, so remember on the way out of the page instead.
    window.addEventListener('pagehide', remember);
    const saved = Number(sessionStorage.getItem(`${storeKey}:scroll`));
    // Only when coming back from an action here or from the editor, not on a fresh visit.
    const from = document.referrer ? new URL(document.referrer).pathname : '';
    if (saved > 0 && (from === window.location.pathname || from === '/questions/editor.php')) {
        scroller.scrollTop = saved;
    }

    document.querySelectorAll('[data-needs-changes]').forEach((button) => {
        button.addEventListener('click', () => askForChanges(button.dataset.needsChanges));
    });

    // ---- Drag to reorder (owner, editing mode) ----
    const sortable = document.querySelector('[data-question-sortable]');
    if (!sortable || !roomSlug || !csrfToken) {
        return;
    }
    const fail = () => app.dialog.alert('The question could not be reordered. Reload the page and try again.', 'Reorder');

    app.on('sortableSort', (itemEl, data, listEl) => {
        if (listEl !== sortable) {
            return;
        }
        const questionId = itemEl?.dataset.questionId;
        if (!questionId) {
            return;
        }
        const form = new URLSearchParams({
            csrf_token: csrfToken,
            room_slug: roomSlug,
            question_id: questionId,
            target_position: String(Number(data?.to ?? 0) + 1),
        });
        fetch('/questions/move.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: form.toString(),
        }).then((response) => {
            if (!response.ok) {
                fail();
            }
        }).catch(fail);
    });
})();
