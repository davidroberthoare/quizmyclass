(() => {
    'use strict';

    const app = new Framework7({
        el: '#app',
        name: 'QuizMyClass',
        theme: 'auto',
        darkMode: 'auto',
    });
    window.quizMyClassApp = app;

    if (!app) {
        throw new Error('Framework7 failed to initialize.');
    }
})();


// Any form with data-confirm asks first (activate, close, reset...).
document.addEventListener('submit', (event) => {
    const form = event.target.closest('form[data-confirm]');
    if (!form || form.dataset.confirmed === '1') {
        return;
    }
    event.preventDefault();
    // The dialog renders HTML and the message can contain names people chose, so escape it here.
    const message = document.createElement('div');
    message.textContent = form.dataset.confirm;
    window.quizMyClassApp.dialog.confirm(message.innerHTML, 'Please confirm', () => {
        form.dataset.confirmed = '1';
        form.submit();
    });
});

document.addEventListener('click', (event) => {
    if (event.target.closest('[data-print]')) {
        window.print();
    }
});
