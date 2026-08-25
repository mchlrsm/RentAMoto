const loginForm = document.querySelector('#login-form');
const loginButton = document.querySelector('#login-button');
const emailInput = document.querySelector('#email');
const passwordInput = document.querySelector('#password');
const passwordToggle = document.querySelector('#password-toggle');
const emailError = document.querySelector('#email-error');
const passwordError = document.querySelector('#password-error');

function showAlert(options) {
    if (typeof Swal !== 'undefined') {
        return Swal.fire(options);
    }

    window.alert(options.text || options.title);
    return Promise.resolve();
}

if (window.loginError && typeof Swal !== 'undefined') {
    showAlert({
        icon: 'error',
        title: 'Login failed',
        text: window.loginError,
        confirmButtonColor: '#2563eb',
    });
}

function clearErrors() {
    emailInput.removeAttribute('aria-invalid');
    passwordInput.removeAttribute('aria-invalid');
    emailError.textContent = '';
    passwordError.textContent = '';
}

function validateFields() {
    clearErrors();
    let isValid = true;

    if (emailInput.value.trim() === '') {
        emailInput.setAttribute('aria-invalid', 'true');
        emailError.textContent = 'Please enter your email address.';
        isValid = false;
    } else if (!emailInput.validity.valid) {
        emailInput.setAttribute('aria-invalid', 'true');
        emailError.textContent = 'Please enter a valid email address.';
        isValid = false;
    }

    if (passwordInput.value === '') {
        passwordInput.setAttribute('aria-invalid', 'true');
        passwordError.textContent = 'Please enter your password.';
        isValid = false;
    }

    if (!isValid) {
        const firstInvalidField = document.querySelector('[aria-invalid="true"]');
        firstInvalidField.focus();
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
});

passwordToggle.addEventListener('click', () => {
    const isPasswordVisible = passwordInput.type === 'text';
    passwordInput.type = isPasswordVisible ? 'password' : 'text';
    passwordToggle.textContent = isPasswordVisible ? 'Show' : 'Hide';
    passwordToggle.setAttribute('aria-label', isPasswordVisible ? 'Show password' : 'Hide password');
    passwordToggle.setAttribute('aria-pressed', String(!isPasswordVisible));
});

loginForm.addEventListener('submit', (event) => {
    event.preventDefault();

    if (!validateFields()) {
        return;
    }

    loginButton.disabled = true;
    loginButton.innerHTML = '<span class="button-spinner" aria-hidden="true"></span> Signing in...';

    if (typeof Swal !== 'undefined') {
        Swal.fire({
            title: 'Signing in...',
            text: 'Checking your account',
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => Swal.showLoading(),
        });
    }

    fetch(loginForm.action, {
        method: 'POST',
        body: new FormData(loginForm),
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            Accept: 'application/json',
        },
    })
        .then(async (response) => {
            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Unable to sign in.');
            }

            return result;
        })
        .then((result) => {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'success',
                    title: 'Welcome back',
                    text: 'Opening your dashboard...',
                    showConfirmButton: false,
                    timer: 900,
                }).then(() => {
                    window.location.href = result.redirect;
                });
            } else {
                window.location.href = result.redirect;
            }
        })
        .catch((error) => {
            if (typeof Swal !== 'undefined') {
                Swal.close();
            }

            showAlert({
                icon: 'error',
                title: 'Login failed',
                text: error.message,
                confirmButtonColor: '#2563eb',
            });

            loginButton.disabled = false;
            loginButton.textContent = 'Log In';
            passwordInput.focus();
        });
});
