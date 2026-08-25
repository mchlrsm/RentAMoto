const registerForm = document.querySelector('#register-form');
const emailInput = document.querySelector('#email');
const passwordInput = document.querySelector('#password');
const confirmPasswordInput = document.querySelector('#confirm_password');
const emailError = document.querySelector('#email-error');
const passwordError = document.querySelector('#password-error');
const confirmPasswordError = document.querySelector('#confirm-password-error');

const passwordRules = {
    length: document.querySelector('#rule-length'),
    upper: document.querySelector('#rule-upper'),
    lower: document.querySelector('#rule-lower'),
    number: document.querySelector('#rule-number'),
    special: document.querySelector('#rule-special'),
};

function updatePasswordRules() {
    const password = passwordInput.value;
    const checks = {
        length: password.length >= 8,
        upper: /[A-Z]/.test(password),
        lower: /[a-z]/.test(password),
        number: /[0-9]/.test(password),
        special: /[^a-zA-Z0-9]/.test(password),
    };

    Object.entries(checks).forEach(([rule, passes]) => {
        passwordRules[rule].classList.toggle('passed', passes);
        passwordRules[rule].setAttribute('aria-label', `${passwordRules[rule].textContent}: ${passes ? 'complete' : 'required'}`);
    });

    return Object.values(checks).every(Boolean);
}

function clearErrors() {
    emailInput.removeAttribute('aria-invalid');
    passwordInput.removeAttribute('aria-invalid');
    confirmPasswordInput.removeAttribute('aria-invalid');
    emailError.textContent = '';
    passwordError.textContent = '';
    confirmPasswordError.textContent = '';
}

function validateRegistration() {
    clearErrors();
    const passwordIsValid = updatePasswordRules();
    let isValid = true;

    if (!emailInput.validity.valid) {
        emailInput.setAttribute('aria-invalid', 'true');
        emailError.textContent = 'Please enter a valid email address.';
        isValid = false;
    }

    if (!passwordIsValid) {
        passwordInput.setAttribute('aria-invalid', 'true');
        passwordError.textContent = 'Complete all password requirements.';
        isValid = false;
    }

    if (confirmPasswordInput.value !== passwordInput.value) {
        confirmPasswordInput.setAttribute('aria-invalid', 'true');
        confirmPasswordError.textContent = 'Passwords do not match.';
        isValid = false;
    }

    if (!isValid) {
        document.querySelector('[aria-invalid="true"]').focus();
    }

    return isValid;
}

emailInput.addEventListener('input', () => {
    emailInput.removeAttribute('aria-invalid');
    emailError.textContent = '';
});

passwordInput.addEventListener('input', () => {
    passwordInput.removeAttribute('aria-invalid');
    passwordError.textContent = '';
    updatePasswordRules();
});

confirmPasswordInput.addEventListener('input', () => {
    confirmPasswordInput.removeAttribute('aria-invalid');
    confirmPasswordError.textContent = '';
});

registerForm.addEventListener('submit', (event) => {
    if (!validateRegistration()) {
        event.preventDefault();
    }
});
