document.querySelectorAll('[data-confirm-delete]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirmDelete || 'Delete this task?')) {
            event.preventDefault();
        }
    });
});

document.querySelectorAll('[data-status-form]').forEach((form) => {
    const status = form.querySelector('select');
    form.querySelector('.status-save').hidden = true;
    status.addEventListener('change', () => form.requestSubmit());
});

const password = document.querySelector('[name="password"]');
const confirmation = document.querySelector('[name="confirm_password"]');
if (password && confirmation) {
    const checkPasswords = () => {
        const mismatch = confirmation.value && password.value !== confirmation.value;
        confirmation.setCustomValidity(mismatch ? 'The passwords do not match.' : '');
    };
    password.addEventListener('input', checkPasswords);
    confirmation.addEventListener('input', checkPasswords);
}

const boardColumns = document.querySelector('.workspace-columns');
if (boardColumns) {
    let drag = null;
    boardColumns.classList.add('workspace-drag-enabled');

    boardColumns.addEventListener('pointerdown', (event) => {
        const handle = event.target.closest('[data-drag-handle]');
        if (!handle || !event.isPrimary || event.button !== 0 || drag) {
            return;
        }
        const card = handle.closest('[data-board-card]');
        drag = {
            handle, card, pointerId: event.pointerId,
            source: card.closest('[data-board-list]'),
            x: event.clientX, y: event.clientY, target: null, active: false,
        };
        handle.setPointerCapture(event.pointerId);
    });

    function setDropTarget(target) {
        drag.target?.classList.remove('workspace-drop-target');
        drag.target = target && target !== drag.source ? target : null;
        drag.target?.classList.add('workspace-drop-target');
    }

    boardColumns.addEventListener('pointermove', (event) => {
        if (!drag || drag.pointerId !== event.pointerId) {
            return;
        }
        if (!drag.active && Math.hypot(event.clientX - drag.x, event.clientY - drag.y) < 6) {
            return;
        }
        drag.active = true;
        drag.card.classList.add('workspace-card-dragging');
        boardColumns.classList.add('workspace-dragging');
        const edges = boardColumns.getBoundingClientRect();
        if (event.clientX > edges.right - 38) {
            boardColumns.scrollLeft += 24;
        } else if (event.clientX < edges.left + 38) {
            boardColumns.scrollLeft -= 24;
        }
        setDropTarget(document.elementFromPoint(event.clientX, event.clientY)?.closest('[data-board-list]'));
    });

    function finishDrag(event) {
        if (!drag || drag.pointerId !== event.pointerId) {
            return;
        }
        if (drag.active && event.type === 'pointerup') {
            setDropTarget(document.elementFromPoint(event.clientX, event.clientY)?.closest('[data-board-list]'));
        }
        const target = event.type === 'pointerup' && drag.active ? drag.target : null;
        const card = drag.card;
        setDropTarget(null);
        card.classList.remove('workspace-card-dragging');
        boardColumns.classList.remove('workspace-dragging');
        drag = null;
        if (target) {
            const form = card.querySelector('[data-move-card]');
            form.elements.list_id.value = target.dataset.boardList;
            form.requestSubmit();
        }
    }

    boardColumns.addEventListener('pointerup', finishDrag);
    boardColumns.addEventListener('pointercancel', finishDrag);
    boardColumns.addEventListener('lostpointercapture', finishDrag);
}

document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    const input = button.previousElementSibling.querySelector('input');
    button.hidden = false;
    button.setAttribute('aria-label', 'Show password');
    button.addEventListener('click', () => {
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.textContent = show ? 'Hide' : 'Show';
        button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented) {
        return;
    }
    if (form.getAttribute('aria-busy') === 'true') {
        event.preventDefault();
        return;
    }
    form.setAttribute('aria-busy', 'true');
});

window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[aria-busy="true"]').forEach((form) => {
        form.removeAttribute('aria-busy');
    });
});
