/**
 * Returns the CSRF token of the current page (from <meta name="csrf-token"> in the layout).
 *
 * The framework requires the token for all requests that can change data (POST, PUT, PATCH, DELETE). Forms send it
 * in a hidden field (<?= $csrf->field() ?>), fetch() requests must send it in the X-CSRF-Token header, e.g.:
 *
 *   fetch(url, {
 *       method: 'POST',
 *       headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken()},
 *       body: JSON.stringify(data)
 *   });
 *
 * @returns {string} The CSRF token, or an empty string if the page does not contain it.
 */
function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}
