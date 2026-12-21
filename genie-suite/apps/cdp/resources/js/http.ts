/** Laravel's CSRF token from its XSRF-TOKEN cookie, for a fetch() outside Inertia. */
export function xsrfToken(): string {
    const cookie = document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='));

    return cookie ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) : '';
}
