// ===== Gym Management System - shared JavaScript =====
document.addEventListener('DOMContentLoaded', function () {

    // 1. Show / hide password: <button data-toggle-password="#inputId"> (a list like "#a, #b" toggles both)
    document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
        button.addEventListener('click', function () {
            const inputs = document.querySelectorAll(button.dataset.togglePassword);
            const icon = button.querySelector('i');
            const show = inputs[0].type === 'password';
            inputs.forEach(function (input) { input.type = show ? 'text' : 'password'; });
            icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
            button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        });
    });

    // 2. "Confirm password" check: <input data-match="#otherInputId">
    document.querySelectorAll('[data-match]').forEach(function (input) {
        const other = document.querySelector(input.dataset.match);
        const check = function () {
            input.setCustomValidity(input.value === other.value ? '' : 'Passwords do not match');
        };
        input.addEventListener('input', check);
        other.addEventListener('input', check);
    });

    // 3. Bootstrap form validation for forms with class "needs-validation".
    //    (The server ALWAYS validates again - this is only for convenience.)
    document.querySelectorAll('form.needs-validation').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            }
            form.classList.add('was-validated');
        });
    });

    // 4. Clicking anywhere in a date / time box opens the calendar or clock picker,
    //    not just the small icon. Typing still works. (Older browsers: icon only.)
    document.querySelectorAll('input[type="date"], input[type="time"]').forEach(function (input) {
        input.addEventListener('click', function () {
            try { input.showPicker(); } catch (e) { /* not supported - the icon still works */ }
        });
    });

    // 5. Frost (light) / Polar Night (dark) switch: <button data-theme-toggle="staff-theme|member-theme|auth-theme">.
    //    The <head> script applies the saved choice on load; this button flips it and remembers it in this browser.
    document.querySelectorAll('[data-theme-toggle]').forEach(function (button) {
        const root = document.documentElement;
        const icon = button.querySelector('i');
        const show = function () {
            const dark = root.getAttribute('data-bs-theme') === 'dark';
            icon.className = dark ? 'bi bi-snow' : 'bi bi-stars';
            const label = dark ? 'Switch to Frost (light mode)' : 'Switch to Polar Night (dark mode)';
            button.setAttribute('aria-label', label);
            button.title = label;
        };
        show();
        button.addEventListener('click', function () {
            const dark = root.getAttribute('data-bs-theme') !== 'dark';
            root.classList.add('theme-fade');                  // colours fade instead of flipping instantly
            root.setAttribute('data-bs-theme', dark ? 'dark' : 'light');
            try { localStorage.setItem(button.dataset.themeToggle, dark ? 'dark' : 'light'); } catch (e) { /* private mode: works until reload */ }
            show();                                            // resets the icon's classes
            void icon.offsetWidth;                             // restart the spin on every click
            icon.classList.add('theme-spin');
            setTimeout(function () { root.classList.remove('theme-fade'); }, 450);
        });
    });

    // 6. Live membership countdown on the member home page: <div class="m-live" data-ends="ISO date">
    document.querySelectorAll('.m-live[data-ends]').forEach(function (box) {
        const ends = new Date(box.dataset.ends).getTime();
        const cell = function (unit) { return box.querySelector('[data-unit="' + unit + '"]'); };
        const pad = function (n) { return String(n).padStart(2, '0'); };
        const tick = function () {
            const left = Math.max(0, Math.floor((ends - Date.now()) / 1000));
            cell('d').textContent = Math.floor(left / 86400);
            cell('h').textContent = pad(Math.floor(left / 3600) % 24);
            cell('m').textContent = pad(Math.floor(left / 60) % 60);
            cell('s').textContent = pad(left % 60);
            if (left === 0) { clearInterval(timer); }
        };
        const timer = setInterval(tick, 1000);
        tick();
    });

    // 7. Auto-close success messages after 5 seconds.
    document.querySelectorAll('.alert-success.alert-dismissible').forEach(function (alert) {
        setTimeout(function () {
            bootstrap.Alert.getOrCreateInstance(alert).close();
        }, 5000);
    });
});
