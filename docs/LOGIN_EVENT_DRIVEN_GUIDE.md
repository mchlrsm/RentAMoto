# RentAMoto Login and Event-Driven Programming Guide

This guide explains the current RentAMoto login and registration system for a beginner who wants to understand the code rather than only paste it from an AI tool.

The application uses:

- HTML for structure
- CSS for appearance and responsive behavior
- JavaScript for browser events and interactive feedback
- PHP for server-side authentication
- MySQLi for database access
- MySQL for storing users
- Sessions for remembering that a user is logged in
- SweetAlert2 for polished loading and error dialogs

The most important rule is this:

> JavaScript improves the experience, but PHP remains the authority. A user is authenticated only after the server checks the database and creates a session.

## 1. What Event-Driven Programming Means

In a traditional step-by-step program, the computer follows instructions from top to bottom:

```text
read input
check input
print result
```

In event-driven programming, the program waits for something to happen. That something is an event:

```text
when the user clicks Login, run the login handler
when the user types, update the field state
when the server responds, show success or failure
```

The basic vocabulary is:

| Concept | Meaning | RentAMoto example |
|---|---|---|
| Event source | The object where an event originates | Login button, form, password input |
| Event | Something that happened | `click`, `submit`, `input`, `keydown` |
| Listener | Code watching for an event | `loginForm.addEventListener(...)` |
| Handler | Function executed after the event | The function inside the listener |
| State | Current information about the interface | Button disabled while login is running |
| Callback | Function passed to another function to run later | `.then(...)` after `fetch()` |
| Publisher | Code announcing that something happened | A notification center publishing `login:success` |
| Subscriber | Code reacting to a published event | A function subscribed to a login event |

The browser is continuously waiting for events. JavaScript registers listeners, then the browser calls those listeners when the matching event occurs.

## 2. The Six Assignment Requirements

### Step 1: Login page setup

The login page contains:

- An email/username input
- A masked password input
- A Login button
- Error or status feedback

The form is in [index.php](../index.php). The password input uses `type="password"`, so the browser hides the characters.

### Step 2: Sources, listeners, and handlers

The form is an event source. Its `submit` event is observed with:

```javascript
loginForm.addEventListener('submit', (event) => {
    // login handler
});
```

The handler prevents duplicate browser behavior, validates the fields, starts loading, and sends the authentication request.

The Login button is also an event source. In the current version, clicking it causes the browser to submit the form. The form's submit listener then handles the login. This is preferable to putting `onclick="..."` directly in HTML because the behavior stays in JavaScript.

### Step 3: Event propagation

DOM events can travel through nested elements. A button is inside a form, which is inside the page.

There are three useful phases:

1. Capturing: the event travels from the document toward the target.
2. Target: the event reaches the element that was interacted with.
3. Bubbling: the event travels back from the target through its parents.

The current login implementation does not need propagation listeners for authentication. That was intentionally removed from the visible page so the user sees a normal login screen. The same concept can be demonstrated safely with a separate teaching example:

```javascript
panel.addEventListener('click', () => {
    console.log('container capture');
}, true);

button.addEventListener('click', () => {
    console.log('button target');
});

panel.addEventListener('click', () => {
    console.log('container bubble');
});
```

The `true` argument enables capture mode. Without it, the container listener uses bubbling mode.

### Step 4: Synchronous versus asynchronous processing

Synchronous work blocks the current thread. If JavaScript performs a long calculation in the browser, the page cannot respond until the calculation ends.

Asynchronous work starts an operation and lets the browser continue handling other events. The current login uses asynchronous `fetch()`:

```javascript
fetch(loginForm.action, options)
    .then(handleResponse)
    .then(handleSuccess)
    .catch(handleFailure);
```

The form is not artificially paused anymore. The loading dialog stays open while the real PHP request is in progress. This is better than a fake timer because the loading state represents actual authentication work.

### Step 5: Common event types

| Required event | Current implementation |
|---|---|
| Mouse | Clicking the Login button submits the form |
| Keyboard | Pressing Enter in a form input submits the form naturally |
| Form | The form `submit` listener validates and prevents bad requests |
| Focus/blur | Inputs receive visible focus styling; validation returns focus to the first invalid field |
| Input | Typing clears the related error state |
|

### Step 6: Observer/Subscriber notification center

The earlier classroom version displayed `login:attempt`, `login:success`, and `login:failed` events in a visible notification center. The visible event log was later removed because the requested product is a normal login page.

The design concept is still useful:

```javascript
const notificationCenter = {
    subscribers: {},

    subscribe(eventName, subscriber) {
        this.subscribers[eventName] ??= [];
        this.subscribers[eventName].push(subscriber);
    },

    publish(eventName, message) {
        (this.subscribers[eventName] ?? []).forEach((subscriber) => subscriber(message));
    },
};
```

`subscribe()` registers observers. `publish()` notifies every observer. The publisher does not need to know what each subscriber does. This is called loose coupling.

## 3. Request Flow: What Happens During Login

A valid login follows this sequence:

```text
User clicks Login or presses Enter
        |
        v
Browser fires form submit event
        |
        v
login.js validates fields
        |
        v
SweetAlert shows loading state
        |
        v
fetch() sends POST data to index.php
        |
        v
PHP reads email and password
        |
        v
MySQLi prepared statement searches users table
        |
        v
password_verify compares submitted password with stored hash
        |
        v
PHP creates the session and returns dashboard.php
        |
        v
JavaScript redirects the browser to dashboard.php
```

An invalid login follows the same path until `password_verify()` fails. PHP returns a safe failure message instead of exposing SQL or server details.

## 4. Understanding `index.php`

### PHP section

```php
<?php
require_once __DIR__ . '/config.php';
```

`<?php` starts PHP mode. `require_once` loads the database/session configuration exactly once. `__DIR__` means the directory containing the current file, so the include works regardless of the current working directory.

```php
if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}
```

`isset()` checks whether a session value exists. If the user is already authenticated, they do not need to see the login form. `header()` sends an HTTP redirect. `exit` is essential because it stops PHP from rendering the rest of the page after redirecting.

```php
$message = '';
$isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
```

`$message` stores a server-side error for normal form requests. `$_SERVER` contains request metadata. The null-coalescing operator `??` supplies an empty string when the header does not exist. The AJAX flag lets PHP return JSON to JavaScript while preserving a normal HTML fallback.

```php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
```

The server only authenticates when the HTTP method is POST. `$_POST` contains submitted form fields. `trim()` removes accidental whitespace from email, but the password is not trimmed because spaces could technically be part of a password.

```php
if ($email === '' || $password === '') {
    $message = 'Please enter both email and password.';
```

This is server-side validation. Browser validation can be bypassed, so the server must repeat important checks.

```php
if ($isAjax) {
    http_response_code(422);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}
```

AJAX clients need a machine-readable response. HTTP status `422` means the submitted data is not acceptable. The JSON object contains a boolean result and a safe message. `exit` prevents HTML from being appended to the JSON.

```php
$db = getDb();
$stmt = $db->prepare('SELECT id, full_name, email, password FROM users WHERE email = ? LIMIT 1');
$stmt->bind_param('s', $email);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
```

`getDb()` creates a MySQLi connection. `prepare()` creates a parameterized SQL statement. The `?` is a placeholder. `bind_param('s', $email)` binds one string value to that placeholder. This is important protection against SQL injection. `execute()` runs the query. `get_result()` receives the database result. `fetch_assoc()` converts the first row into an associative array such as `$user['password']`.

```php
if ($user && password_verify($password, $user['password'])) {
```

The first condition checks that a user was found. `password_verify()` compares the submitted plain-text password to the one-way hash stored in the database. The application never needs to decrypt a password.

```php
$_SESSION['user_id'] = (int) $user['id'];
$_SESSION['user_name'] = $user['full_name'];
$_SESSION['user_email'] = $user['email'];
```

These assignments create the authenticated session state. Casting the database ID to an integer makes the expected type explicit. The password is never placed in the session.

```php
if ($isAjax) {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'redirect' => 'dashboard.php']);
    exit;
}

header('Location: dashboard.php');
exit;
```

An AJAX request receives JSON containing the next location. A normal browser POST receives an HTTP redirect. Both paths lead to the same protected dashboard.

```php
$message = 'Invalid email or password.';
```

The same generic message is used whether the email does not exist or the password is wrong. This avoids revealing which accounts exist.

### HTML section

```html
<!doctype html>
<html lang="en">
```

The doctype selects modern HTML behavior. The `lang` attribute helps screen readers and translation tools.

```html
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
```

The first line sets character encoding. The viewport line makes the layout use the real device width on mobile instead of pretending to be a desktop screen.

```html
<link rel="stylesheet" href="assets/style.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="assets/login.js" defer></script>
```

The stylesheet controls appearance. SweetAlert2 provides polished dialogs. `defer` makes the browser download the script without blocking HTML parsing and execute it after the document has been parsed.

```html
<section class="login-card">
```

The section is the visual container for the form. CSS gives it width, spacing, shadow, and responsive behavior.

```php
<?php if ($message !== ''): ?>
    <script>
        window.loginError = <?php echo json_encode($message, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    </script>
<?php endif; ?>
```

This PHP template conditionally creates a JavaScript value only when a normal server request has an error. `json_encode()` safely serializes the message for JavaScript. The `JSON_HEX_*` flags reduce the risk of special characters becoming executable markup.

```html
<form method="POST" action="index.php" class="login-form" id="login-form">
```

The form sends POST data to `index.php`. The `id` lets JavaScript find this exact form. The form still has a meaningful native action, so it remains understandable and usable without JavaScript.

```html
<label for="email">Email</label>
<input id="email" name="email" type="email" autocomplete="username" required>
```

The label's `for` matches the input's `id`, which improves accessibility. The `name` is the key PHP reads from `$_POST`. `type="email"` provides browser semantics. `autocomplete="username"` supports password managers. `required` gives the browser a basic constraint.

```html
<label for="password">Password</label>
<div class="password-wrap">
    <input id="password" name="password" type="password" autocomplete="current-password" required>
    <button type="button" id="password-toggle" aria-label="Show password" aria-pressed="false">Show</button>
</div>
```

`type="password"` masks input. The toggle is a real button, not a clickable `div`, so keyboard users can reach it. `aria-label` describes its purpose to assistive technology. `aria-pressed` communicates its on/off state.

## 5. Understanding `assets/login.js`

```javascript
const loginForm = document.querySelector('#login-form');
```

`document` represents the HTML page. `querySelector()` finds the first element matching a CSS selector. The reference is cached so the code does not repeatedly search the document.

```javascript
const loginButton = document.querySelector('#login-button');
const emailInput = document.querySelector('#email');
const passwordInput = document.querySelector('#password');
```

These constants cache the controls used during validation and state changes. `const` prevents accidental reassignment of the element references.

```javascript
function showAlert(options) {
    if (typeof Swal !== 'undefined') {
        return Swal.fire(options);
    }

    window.alert(options.text || options.title);
    return Promise.resolve();
}
```

This function isolates the SweetAlert dependency. `typeof Swal !== 'undefined'` avoids a `ReferenceError` if the CDN fails. The fallback uses the browser's built-in alert. Returning a resolved Promise gives callers a consistent asynchronous shape.

```javascript
if (window.loginError && typeof Swal !== 'undefined') {
    showAlert({ ... });
}
```

The server may place an error in `window.loginError` after a normal POST. The script displays it once when the page loads.

```javascript
function clearErrors() {
    emailInput.removeAttribute('aria-invalid');
    passwordInput.removeAttribute('aria-invalid');
    emailError.textContent = '';
    passwordError.textContent = '';
}
```

This resets the visual and accessibility error state before a new validation pass. `textContent` is used instead of `innerHTML` because it treats text as text rather than HTML.

```javascript
function validateFields() {
    clearErrors();
    let isValid = true;
```

The function begins with a clean state. `isValid` accumulates the result of multiple independent checks.

```javascript
if (emailInput.value.trim() === '') {
    emailInput.setAttribute('aria-invalid', 'true');
    emailError.textContent = 'Please enter your email address.';
    isValid = false;
} else if (!emailInput.validity.valid) {
    ...
}
```

The first branch handles an empty field. The second uses the browser's validity API to catch malformed email input. The field-specific message is more useful than a generic failure.

```javascript
if (!isValid) {
    const firstInvalidField = document.querySelector('[aria-invalid="true"]');
    firstInvalidField.focus();
}
```

After a failed validation, keyboard focus moves to the first problem. This is an accessibility behavior, not just a visual feature.

```javascript
emailInput.addEventListener('input', () => {
    emailInput.removeAttribute('aria-invalid');
    emailError.textContent = '';
});
```

`input` fires whenever the value changes, including typing, paste, and mobile input. The listener removes stale feedback as the user corrects the field.

```javascript
passwordToggle.addEventListener('click', () => {
    const isPasswordVisible = passwordInput.type === 'text';
    passwordInput.type = isPasswordVisible ? 'password' : 'text';
```

The click event is the event source. The current type determines the next type. The ternary operator has the form `condition ? valueIfTrue : valueIfFalse`.

```javascript
passwordToggle.textContent = isPasswordVisible ? 'Show' : 'Hide';
passwordToggle.setAttribute('aria-label', isPasswordVisible ? 'Show password' : 'Hide password');
passwordToggle.setAttribute('aria-pressed', String(!isPasswordVisible));
```

The visible label, accessible label, and pressed state all change together. That is an example of keeping UI state consistent.

### The submit handler

```javascript
loginForm.addEventListener('submit', (event) => {
    event.preventDefault();
```

This is the main event-driven handler. The browser normally navigates immediately after a form submit. `preventDefault()` stops that default action so JavaScript can validate and perform the request while showing a loading state.

```javascript
if (!validateFields()) {
    return;
}
```

Invalid input exits early. No request is sent for an incomplete form.

```javascript
loginButton.disabled = true;
loginButton.innerHTML = '<span class="button-spinner" aria-hidden="true"></span> Signing in...';
```

The button becomes disabled to prevent duplicate requests. Its label changes to communicate state. The spinner is decorative, so `aria-hidden="true"` prevents it from creating confusing screen-reader output.

```javascript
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
```

This opens a modal loading state. Outside clicks and Escape cannot dismiss it while authentication is running. `didOpen` is a callback: SweetAlert invokes it after the dialog exists.

```javascript
fetch(loginForm.action, {
    method: 'POST',
    body: new FormData(loginForm),
    headers: {
        'X-Requested-With': 'XMLHttpRequest',
        Accept: 'application/json',
    },
})
```

`fetch()` starts a real asynchronous HTTP request. `FormData` collects the form values without manually concatenating strings. The headers tell PHP that JavaScript expects JSON.

```javascript
.then(async (response) => {
    const result = await response.json();

    if (!response.ok || !result.success) {
        throw new Error(result.message || 'Unable to sign in.');
    }

    return result;
})
```

A Promise represents a future result. `.then()` registers a callback for a response. `response.ok` is true for successful HTTP statuses. `response.json()` parses JSON asynchronously. Throwing an Error moves control to `.catch()`.

```javascript
.then((result) => {
    if (typeof Swal !== 'undefined') {
        Swal.fire({ ... }).then(() => {
            window.location.href = result.redirect;
        });
    } else {
        window.location.href = result.redirect;
    }
})
```

On success, a short confirmation is shown and the browser navigates to the server-provided dashboard path. This is not fake authentication: the redirect is returned only after PHP has verified the database password.

```javascript
.catch((error) => {
    if (typeof Swal !== 'undefined') {
        Swal.close();
    }

    showAlert({
        icon: 'error',
        title: 'Login failed',
        text: error.message,
    });

    loginButton.disabled = false;
    loginButton.textContent = 'Log In';
    passwordInput.focus();
});
```

`catch()` handles network errors, invalid credentials, and server validation responses. The loading dialog closes. The controls return to their usable state. The password receives focus so the user can retry without hunting for the field.

## 6. Understanding `assets/register.js`

Registration uses the same event-driven pattern, but it has more validation rules.

```javascript
const registerForm = document.querySelector('#register-form');
```

This caches the registration form as the event source.

```javascript
const passwordRules = {
    length: document.querySelector('#rule-length'),
    upper: document.querySelector('#rule-upper'),
    lower: document.querySelector('#rule-lower'),
    number: document.querySelector('#rule-number'),
    special: document.querySelector('#rule-special'),
};
```

The object maps each password rule name to its display element. This makes it possible to update all rules with a loop rather than repeating nearly identical code five times.

```javascript
const checks = {
    length: password.length >= 8,
    upper: /[A-Z]/.test(password),
    lower: /[a-z]/.test(password),
    number: /[0-9]/.test(password),
    special: /[^a-zA-Z0-9]/.test(password),
};
```

Each regular expression tests one policy. The result is a boolean. `[^a-zA-Z0-9]` means any character that is not a letter or number, which acts as the special-character check.

```javascript
Object.entries(checks).forEach(([rule, passes]) => {
    passwordRules[rule].classList.toggle('passed', passes);
});
```

`Object.entries()` produces key/value pairs. `forEach()` calls the callback once per pair. `classList.toggle(className, condition)` adds the class when the condition is true and removes it when false.

```javascript
registerForm.addEventListener('submit', (event) => {
    if (!validateRegistration()) {
        event.preventDefault();
    }
});
```

The browser only submits when custom validation succeeds. The PHP server repeats every important rule, because JavaScript can be disabled or bypassed.

## 7. Understanding `config.php`

```php
session_start();
```

This starts or resumes a PHP session. It must happen before reading or writing `$_SESSION`.

```php
const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_NAME = 'rentamoto';
const DB_USER = 'root';
const DB_PASS = '';
```

These constants hold local XAMPP connection settings. `127.0.0.1` forces a TCP connection and avoids the Unix socket problem that can occur with `localhost` on macOS. Production credentials should come from environment configuration, not be committed in source code.

```php
function getDb(): mysqli
{
    $db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
```

The function creates one MySQLi connection. `: mysqli` is a return type declaration documenting that the function returns a MySQLi object.

```php
if ($db->connect_error) {
    die('Database connection failed: ' . $db->connect_error . '. Make sure MySQL is running in XAMPP.');
}
```

The connection error property is checked. `die()` stops the request. For a public production system, this message should be logged privately and replaced with a generic user-facing message because connection details can reveal infrastructure information.

```php
$db->set_charset('utf8mb4');
return $db;
```

UTF-8 compatibility is set explicitly. The connection is returned to the caller.

## 8. Understanding `setup_db.php` and `schema.sql`

`setup_db.php` connects to MySQL without selecting a database, creates the `rentamoto` database, selects it, creates the `users` table, and inserts a demo account.

The users table contains:

- `id`: unique auto-incrementing primary key
- `full_name`: user's display name
- `email`: unique login identifier
- `password`: a 255-character hash, never plain text
- `created_at`: automatic creation timestamp

`schema.sql` expresses the same structure as SQL. It is useful when importing the database through phpMyAdmin.

The demo password is hashed with `password_hash()`. A hash is deliberately one-way. During login, `password_verify()` checks it without recovering the original password.

## 9. Understanding `dashboard.php` and `logout.php`

```php
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}
```

This is a route guard. A user who has not logged in cannot access the dashboard just by typing its URL.

```php
$userName = $_SESSION['user_name'] ?? 'Customer';
```

The dashboard uses the stored session name. The fallback prevents an undefined variable if the session lacks a name.

```php
echo htmlspecialchars($userName, ENT_QUOTES, 'UTF-8');
```

User-controlled text is escaped before being placed in HTML. This prevents a name containing HTML or script from becoming executable markup.

Logout performs:

```php
session_unset();
session_destroy();
header('Location: index.php');
exit;
```

The session values are removed, the session is destroyed, and the user returns to login.

## 10. CSS Concepts You Need to Know

### Box sizing

```css
* {
    box-sizing: border-box;
}
```

With `border-box`, an element's declared width includes padding and border. This makes responsive sizing easier to reason about.

### Responsive layout

```css
.login-card {
    width: 100%;
    max-width: 420px;
}
```

The card can shrink on mobile but will not grow beyond 420 pixels on larger screens.

```css
@media (max-width: 620px) {
    .login-card {
        padding: 24px 18px;
    }
}
```

A media query changes styles at smaller widths. This is how the page adapts to 320px, 375px, 390px, and 430px screens.

### Focus and invalid state

```css
.login-form input:focus {
    box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15);
}

.login-form input[aria-invalid="true"] {
    border-color: #dc2626;
}
```

The first selector responds to keyboard or pointer focus. The second selector responds to JavaScript's accessibility state. Color is supported by a text error message, so color is not the only signal.

### Reduced motion

```css
@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation-duration: 0.01ms !important;
        transition-duration: 0.01ms !important;
    }
}
```

This respects users who request less animation in their operating system or browser settings.

## 11. Why Client and Server Validation Both Exist

Client-side validation is fast and friendly:

- It avoids unnecessary network requests.
- It gives immediate feedback.
- It can focus the invalid field.

Server-side validation is authoritative:

- The client can be bypassed.
- Requests can be made with curl or custom scripts.
- The database must never trust browser code.

A secure application uses both. Client validation improves usability; server validation protects the system.

## 12. Why Prepared Statements Matter

This is unsafe:

```php
$sql = "SELECT * FROM users WHERE email = '$email'";
```

A malicious value could change the SQL command.

This is safer:

```php
$stmt = $db->prepare('SELECT * FROM users WHERE email = ?');
$stmt->bind_param('s', $email);
$stmt->execute();
```

The SQL structure and user value are kept separate. The database treats the bound value as data, not executable SQL.

## 13. Why Password Hashing Matters

Never store this:

```text
admin123
```

Store a hash such as:

```text
$2y$12$...
```

`password_hash()` automatically creates a salt and chooses a secure password algorithm. `password_verify()` safely compares a submitted password to the stored result. Even if the database is exposed, the original password is not directly visible.

## 14. Testing Checklist

### Login behavior

- Open `http://localhost/RentAMoto/`.
- Submit both fields empty.
- Submit a malformed email.
- Submit a wrong password.
- Submit `admin@rentamoto.com` and `admin123`.
- Click Login repeatedly quickly.
- Press Enter from the password field.
- Toggle password visibility with mouse and keyboard.
- Disable JavaScript and confirm normal PHP login still works.

### Registration behavior

- Open `http://localhost/RentAMoto/register.php`.
- Try an invalid email.
- Try a password shorter than 8 characters.
- Try a password without uppercase, lowercase, number, or special character.
- Try mismatched confirmation passwords.
- Register with a valid password such as `RentAMoto#2026`.
- Try registering the same email twice.

### Responsive behavior

Test browser widths around:

- 320px
- 375px
- 390px
- 430px
- Desktop width

Check for horizontal scrolling, clipped buttons, broken labels, and unusable spacing.

### Event-driven questions

Be able to answer:

1. What is the event source when the user logs in?
2. Why is the form's `submit` event more reliable than only listening for button clicks?
3. What does `preventDefault()` stop?
4. Why is `fetch()` asynchronous?
5. What happens in `.then()` and `.catch()`?
6. Why is the button disabled during a request?
7. What happens if the server rejects the credentials?
8. Why must PHP validate again if JavaScript already validates?
9. What is the difference between capturing and bubbling?
10. How would an Observer/Subscriber notification center reduce coupling?

## 15. A Short Defense Explanation

A clear explanation of this project would be:

> The login page is event-driven because it waits for user actions such as form submission, typing, and password-toggle clicks. JavaScript registers listeners and updates the interface in response to those events. On submit, it validates the fields, disables the button to prevent duplicate requests, shows a loading dialog, and asynchronously sends the form to PHP using fetch. PHP uses a prepared MySQLi statement to find the user and password_verify to validate the password. If authentication succeeds, PHP creates a session and returns a dashboard redirect. If it fails, the client restores the form and shows a safe error. JavaScript improves the experience, but the PHP server remains responsible for authentication and security.

That explanation demonstrates understanding of event sources, listeners, handlers, asynchronous processing, validation, database access, sessions, and security without pretending that the browser authenticates the user.
