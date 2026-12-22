import authService from '@/services/authService'

export default async function authGuard({ to, stores }) {
    const { user, appSettings, errorHandler } = stores

    // No authenticated user on the front-end side, we try to
    // get an active user from the back-end side
    if (! user.isAuthenticated) {
        try {
            const response = await authService.getCurrentUser({ returnError: true })
            const currentUser = response.data

            await user.loginAs({
                id: currentUser.id,
                name: currentUser.name,
                email: currentUser.email,
                oauth_provider: currentUser.oauth_provider,
                authenticated_by_proxy: currentUser.authenticated_by_proxy,
                preferences: currentUser.preferences,
                isAdmin: currentUser.is_admin,
                emailVerificationSatisfied: currentUser.email_verification_satisfied,
                pendingEmail: currentUser.pending_email,
            })

            for (const [key, value] of Object.entries(currentUser.appSettings || {})) {
                appSettings[key] = value
            }
        } catch (error) {
            // With an auth proxy, the login view is unreachable so redirecting to it would loop.
            // The error page must be returned by the guard because a pushed navigation
            // would be cancelled by the login redirection.
            if (appSettings.$2fauth.config.proxyAuth) {
                errorHandler.parse(error)

                return { name: 'genericError' }
            }
        }
    }

    if (! user.isAuthenticated) {
        return to.meta.restoreAfterLogin
            ? { name: 'login', query: { redirect: to.fullPath } }
            : { name: 'login' }
    }

    return true
}