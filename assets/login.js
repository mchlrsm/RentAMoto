/**
 * Login page behaviour — written as subscribers to the shared event core in app.js.
 *
 * There is no submit listener here. app.js owns the single delegated `submit`
 * listener and publishes the stages of the login; this file reacts to them:
 *
 *   form:validate  → block the request when the fields are wrong (cancellable)
 *   form:submit    → open the SweetAlert loading dialog
 *   form:success   → success dialog, then redirect
 *   form:error     → restore the form and explain the failure
 *
 * The publisher does not know SweetAlert exists. Swapping the dialog library means
 * editing this file only.
 */
(function () {
    'use strict';

    const loginForm     = document.querySelector('#login-form');
    const loginButton   = document.querySelector('#login-button');
    const emailInput    = document.querySelector('#email');
    const passwordInput = document.querySelector('#password');
    const passwordToggle = document.querySelector('#password-toggle');
    const emailError    = document.querySelector('#email-error');
    const passwordError = document.querySelector('#password-error');

    const hasSwal = () => typeof Swal !== 'undefined';

    function showAlert(options) {
        if (hasSwal()) {
            return Swal.fire(options);
        }

        window.alert(options.text || options.title);

        return Promise.resolve();
    }

    function fieldError(input, element, message) {
        input.setAttribute('aria-invalid', 'true');
        element.textContent = message;
    }

    // A server-rendered failure from a non-JavaScript POST.
    if (window.loginError) {
        showAlert({
            icon: 'error',
            title: 'Login failed',
            text: window.loginError,
            confirmButtonColor: '#2563eb',
        });
    }

    // --- mouse event: the password toggle -------------------------------------
    passwordToggle?.addEventListener('click', () => {
        const visible = passwordInput.type === 'text';

        passwordInput.type = visible ? 'password' : 'text';
        passwordToggle.textContent = visible ? 'Show' : 'Hide';
        passwordToggle.setAttribute('aria-label', visible ? 'Show password' : 'Hide password');
        passwordToggle.setAttribute('aria-pressed', String(!visible));

        RAM.publish('password:visibility', { visible: !visible });
    });

    // --- subscriber: validate before the request leaves the browser -----------
    RAM.subscribe('form:validate', (gate) => {
        if (gate.form !== loginForm) {
            return;
        }

        emailInput.removeAttribute('aria-invalid');
        passwordInput.removeAttribute('aria-invalid');
        emailError.textContent = '';
        passwordError.textContent = '';

        if (emailInput.value.trim() === '') {
            fieldError(emailInput, emailError, 'Please enter your email address.');
            gate.cancel('email-missing');
        } else if (!emailInput.validity.valid) {
            fieldError(emailInput, emailError, 'Please enter a valid email address.');
            gate.cancel('email-invalid');
        }

        if (passwordInput.value === '') {
            fieldError(passwordInput, passwordError, 'Please enter your password.');
            gate.cancel('password-missing');
        }

        if (gate.cancelled) {
            document.querySelector('[aria-invalid="true"]')?.focus();
        }
    });

    // --- subscriber: loading state -------------------------------------------
    RAM.subscribe('form:submit', ({ form }) => {
        if (form !== loginForm) {
            return;
        }

        RAM.publish('login:attempt', { email: emailInput.value.trim() });

        loginButton.innerHTML = '<span class="button-spinner" aria-hidden="true"></span> Signing in...';

        if (hasSwal()) {
            Swal.fire({
                title: 'Signing in...',
                text: 'Checking your account',
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false,
                didOpen: () => Swal.showLoading(),
            });
        }
    });

    // --- subscriber: success --------------------------------------------------
    RAM.subscribe('form:success', (outcome) => {
        if (outcome.form !== loginForm) {
            return;
        }

        outcome.handled = true;   // take over from app.js's default redirect
        RAM.publish('login:success', { redirect: outcome.result.redirect });

        if (!hasSwal()) {
            window.location.href = outcome.result.redirect;
            return;
        }

        Swal.fire({
            icon: 'success',
            title: 'Welcome back',
            text: 'Opening your dashboard...',
            showConfirmButton: false,
            timer: 900,
        }).then(() => {
            window.location.href = outcome.result.redirect;
        });
    });

    // --- subscriber: failure --------------------------------------------------
    RAM.subscribe('form:error', (failure) => {
        if (failure.form !== loginForm) {
            return;
        }

        failure.handled = true;
        RAM.publish('login:failed', { message: failure.error.message });

        if (hasSwal()) {
            Swal.close();
        }

        showAlert({
            icon: 'error',
            title: 'Login failed',
            text: failure.error.message,
            confirmButtonColor: '#2563eb',
        });

        loginButton.textContent = 'Log In';
        passwordInput.focus();
    });
}());
