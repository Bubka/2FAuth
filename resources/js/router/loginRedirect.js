/**
 * Resolves the location a user must be sent back to once signed in.
 *
 * Only routes flagged with `meta.restoreAfterLogin` can be restored, and only when the
 * target is an internal path. Anything else falls back to the default route, which prevents
 * the redirect parameter from being used to send users anywhere else.
 *
 * @param {import('vue-router').Router} router
 * @param {unknown} redirect The value of the `redirect` query parameter
 * @param {string} fallbackName Name of the route to use when the redirect is missing or not allowed
 * @returns {import('vue-router').RouteLocationRaw}
 */
export function resolveLoginRedirect(router, redirect, fallbackName = 'accounts') {
    const fallback = { name: fallbackName }

    // A protocol-relative url (//host) or a backslash would be resolved as an external location
    if (typeof redirect !== 'string' || ! redirect.startsWith('/') || redirect.startsWith('//') || redirect.includes('\\')) {
        return fallback
    }

    const resolved = router.resolve(redirect)

    return resolved.matched.some(route => route.meta.restoreAfterLogin) ? resolved.fullPath : fallback
}
