import { httpClientFactory } from '@/services/httpClientFactory'

const apiClient = httpClientFactory('api')
const webClient = httpClientFactory('web')

export default {
    /**
     * Get current signed-in user preferences
     * 
     * @returns promise
     */
    getPreferences(config = {}) {
        return apiClient.get('/user/preferences', { ...config })
    },

    /**
     * Update a user preference
     * 
     * @param {string} name 
     * @param {any} value 
     * @returns promise
     */
    updatePreference(name, value, config = {}) {
        return apiClient.put('/user/preferences/' + name, { value: value }, { ...config })
    },

    /**
     * Get all webauthn devices
     * 
     * @param {string} name 
     * @param {any} value 
     * @returns promise
     */
    getWebauthnDevices(config = {}) {
        return webClient.get('/webauthn/credentials', { ...config })
    },

    /**
     * Tell whether a password confirmation is required to perform a sensitive action
     * 
     * @returns promise
     */
    getPasswordConfirmationStatus(config = {}) {
        return webClient.get('/confirm-password', { ...config })
    },

    /**
     * Get the webauthn status: the registered devices, the number of unused recovery codes
     * and the account recovery requested by email, if any
     *
     * @returns promise
     */
    getWebauthnStatus(config = {}) {
        return webClient.get('/webauthn', { ...config })
    },

    /**
     * Generate a new set of webauthn recovery codes, invalidating the previous one
     *
     * @returns promise
     */
    generateRecoveryCodes(config = {}) {
        return webClient.post('/webauthn/recovery-codes', {}, { ...config })
    },

    /**
     * Revoke all the webauthn recovery codes
     *
     * @returns promise
     */
    revokeRecoveryCodes(config = {}) {
        return webClient.delete('/webauthn/recovery-codes', { ...config })
    },

    /**
     * Cancel the account recovery requested by email
     *
     * @returns promise
     */
    cancelRecoveryRequest(config = {}) {
        return webClient.delete('/webauthn/recovery-request', { ...config })
    },

    /**
     * Revoke a webauthn device
     * 
     * @param {string} name 
     * @param {any} value 
     * @returns promise
     */
    revokeWebauthnDevice(credentialId, config = {}) {
        return webClient.delete('/webauthn/credentials/' + credentialId, { ...config })
    },

    /**
     * Get all user PATs
     * 
     * @param {*} config 
     * @returns promise
     */
    getPersonalAccessTokens(config = {}) {
        return webClient.get('/oauth/personal-access-tokens', { ...config })
    },

    /**
     * Delete a user PAT
     * 
     * @param {*} tokenId 
     * @returns promise
     */
    deletePersonalAccessToken(tokenId, config = {}) {
        return webClient.delete('/oauth/personal-access-tokens/' + tokenId, { ...config })
    },

    /**
     * Send a new confirmation link for the pending email change
     * 
     * @returns promise
     */
    resendEmailChangeLink(config = {}) {
        return webClient.post('/user/email-change/resend', {}, { ...config })
    },

    /**
     * Cancel the pending email change
     * 
     * @returns promise
     */
    cancelEmailChange(config = {}) {
        return webClient.delete('/user/email-change', { ...config })
    },

    /**
     * Get all registered users
     * 
     * @returns promise
     */
    getAll(config = {}) {
        return apiClient.get('/users', { ...config })
    },

    /**
     * Get a registered user by id
     * 
     * @returns promise
     */
    getById(id, config = {}) {
        return apiClient.get('/users/' + id, { ...config })
    },

    /**
     * Reset user password
     * 
     * @returns promise
     */
    resetPassword(id, config = {}) {
        return apiClient.patch('/users/' + id + '/password/reset', {}, { ...config })
    },

    /**
     * Generate a link letting an SSO user turn its account into a local one
     *
     * @param {number} id
     * @returns promise
     */
    createSsoConversionLink(id, config = {}) {
        return apiClient.post('/users/' + id + '/sso-conversion', {}, { ...config })
    },

    /**
     * Send a verification link to the email address of an unverified user
     *
     * @param {number} id
     * @returns promise
     */
    sendVerificationLink(id, config = {}) {
        return apiClient.post('/users/' + id + '/email/verification-link', {}, { ...config })
    },

    /**
     * Delete user
     * 
     * @returns promise
     */
    delete(id, config = {}) {
        return apiClient.delete('/users/' + id, { ...config })
    },

    /**
     * Promote or demote user from the admin role
     * 
     * @returns promise
     */
    promote(id, payload, config = {}) {
        return apiClient.patch('/users/' + id + '/promote', payload, { ...config })
    },

    /**
     * Purge user's PATs
     * 
     * @returns promise
     */
    revokePATs(id, config = {}) {
        return apiClient.delete('/users/' + id + '/pats', { ...config })
    },

    /**
     * Purge user's PATs
     * 
     * @returns promise
     */
    revokeWebauthnCredentials(id, config = {}) {
        return apiClient.delete('/users/' + id + '/credentials', { ...config })
    },

    /**
     * Get user's authentication logs
     * 
     * @returns promise
     */
    getauthentications(id, period = 12, limit, config = {}) {
        return apiClient.get('/users/' + id + '/authentications?period=' + period + (limit ? '&limit=' + limit : ''), { ...config })
    },
    
}