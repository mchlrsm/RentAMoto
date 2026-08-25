/**
 * Registration page — subscribers again, plus one local `input` listener for the
 * live password checklist.
 *
 * This form posts normally (no data-async), so PHP renders the next page. The
 * cancellable `form:validate` event still runs first, which is what stops a bad
 * submission before it leaves the browser.
 */
(function () {
    'use strict';

    const registerForm  = document.querySelector('#register-form');
    const emailInput    = document.querySelector('#email');
    const passwordInput = document.querySelector('#password');
    const confirmInput  = document.querySelector('#confirm_password');
    const emailError    = document.querySelector('#email-error');
    const passwordError = document.querySelector('#password-error');
    const confirmError  = document.querySelector('#confirm-password-error');

    const rules = {
        length:  document.querySelector('#rule-length'),
        upper:   document.querySelector('#rule-upper'),
        lower:   document.querySelector('#rule-lower'),
        number:  document.querySelector('#rule-number'),
        special: document.querySelector('#rule-special'),
    };

    function checkPassword() {
        const value = passwordInput.value;
        const checks = {
            length:  value.length >= 8,
            upper:   /[A-Z]/.test(value),
            lower:   /[a-z]/.test(value),
            number:  /[0-9]/.test(value),
            special: /[^a-zA-Z0-9]/.test(value),
        };

        Object.entries(checks).forEach(([rule, passes]) => {
            rules[rule].classList.toggle('passed', passes);
            rules[rule].setAttribute('aria-label', `${rules[rule].textContent}: ${passes ? 'complete' : 'required'}`);
        });

        return Object.values(checks).every(Boolean);
    }

    // --- input event: the checklist updates on every keystroke ----------------
    passwordInput.addEventListener('input', () => {
        const allPass = checkPassword();
        RAM.publish('password:strength', { valid: allPass });
    });

    // --- subscriber: cancel the submit when anything is wrong ----------------
    RAM.subscribe('form:validate', (gate) => {
        if (gate.form !== registerForm) {
            return;
        }

        [emailInput, passwordInput, confirmInput].forEach((input) => input.removeAttribute('aria-invalid'));
        [emailError, passwordError, confirmError].forEach((element) => (element.textContent = ''));

        if (!emailInput.validity.valid) {
            emailInput.setAttribute('aria-invalid', 'true');
            emailError.textContent = 'Please enter a valid email address.';
            gate.cancel('email-invalid');
        }

        if (!checkPassword()) {
            passwordInput.setAttribute('aria-invalid', 'true');
            passwordError.textContent = 'Complete all password requirements.';
            gate.cancel('password-weak');
        }

        if (confirmInput.value !== passwordInput.value) {
            confirmInput.setAttribute('aria-invalid', 'true');
            confirmError.textContent = 'Passwords do not match.';
            gate.cancel('password-mismatch');
        }

        if (gate.cancelled) {
            document.querySelector('[aria-invalid="true"]')?.focus();
        }
    });

    // The server validates all of this again — the browser is only a convenience.
    RAM.subscribe('form:invalid', ({ reason }) => {
        RAM.publish('notify', { type: 'error', message: 'Please fix the highlighted fields.' });
        console.debug('registration blocked:', reason);
    });
}());
