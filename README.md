# Login Lock for Joomla 3

Login Lock is a Joomla 3 system plugin that hides Joomla authentication entry points until a trusted browser is temporarily unlocked with a secret URL.

When protected routes are locked, visitors are redirected to the public site homepage instead of seeing the login form.

## Compatibility

- Joomla 3.4 through 3.9
- PHP 5.6+
- MySQL-compatible Joomla database

## Protected routes

Login Lock protects:

- `/administrator`
- `/administrator/`
- `/administrator/index.php`
- `index.php?option=com_users&view=login`
- `index.php?option=com_users&view=registration`
- `index.php?option=com_users&view=reset`
- `index.php?option=com_users&view=remind`
- SEF URLs that Joomla resolves to the same `com_users` authentication views

## How unlocking works

1. Configure the plugin and set a secret key.
2. Open the unlock URL in the browser that should be trusted:

   ```text
   https://example.com/?loginlock=SECRET_KEY
   ```

3. If the key is valid, Login Lock creates a random browser token, stores only its SHA-256 hash in the Joomla database, sends an HttpOnly cookie, and redirects to `/administrator/`.
4. Only browsers with a valid cookie can access the protected authentication routes until the token expires.

## Security notes

- The secret key is not stored in plaintext. When the plugin settings are saved, the new secret is converted to a SHA-256 hash and the input field is cleared.
- Unlock tokens are never stored in plaintext; only token hashes are stored.
- Secret comparison uses constant-time comparison when available, with a PHP 5.6-compatible fallback.
- Cookies are HttpOnly, use `SameSite=Lax`, and use the `Secure` flag when HTTPS is detected.
- If the database storage is unavailable or invalid, protected routes remain unavailable and redirect to the public site homepage.

## Plugin settings

- **New secret key**: enter a value only when setting or replacing the key.
- **Unlock duration (hours)**: defaults to 24 hours.
- **Unlock URL parameter**: defaults to `loginlock`.
- **Status**: shows whether active unlock sessions exist and the longest remaining time.

## Installation

Build the installable ZIP package:

```bash
./build.sh
```

Then install the generated ZIP from Joomla administrator:

```text
Extensions → Manage → Install
```

After installation:

1. Open `Extensions → Plugins`.
2. Find `System - Login Lock`.
3. Enter a new secret key.
4. Save the plugin.
5. Enable the plugin.
6. Visit `/?loginlock=SECRET_KEY` to unlock the current browser.

## Development

Run a PHP syntax check:

```bash
find . -path ./.git -prune -o -name '*.php' -print -exec php -l {} \;
```
