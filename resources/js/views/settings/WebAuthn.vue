<script setup>
    import tabs from './tabs'
    import UnverifiedBlock from '@/components/UnverifiedBlock.vue'
    import userService from '@/services/userService'
    import { webauthnService } from '@/services/webauthn/webauthnService'
    import { useAppSettingsStore } from '@/stores/appSettings'
    import { useUserStore } from '@/stores/user'
    import { useNotify, TabBar } from '@2fauth/ui'
    import { UseColorMode } from '@vueuse/components'
    import { useI18n } from 'vue-i18n'
    import { useErrorHandler } from '@2fauth/stores'
    import { LucideCheck, LucideCirclePlus, LucideLoaderCircle } from '@lucide/vue'
    import ConfirmPassword from '@/components/ConfirmPassword.vue'

    const errorHandler = useErrorHandler()
    const { t } = useI18n()
    const $2fauth = inject('2fauth')
    const user = useUserStore()
    const appSettings = useAppSettingsStore()
    const notify = useNotify()
    const router = useRouter()
    const route = useRoute()
    const { copy } = useClipboard({ legacy: true })
    const returnTo = useStorage($2fauth.prefix + 'returnTo', 'accounts')
    const activeLoginForm = useStorage($2fauth.prefix + 'activeLoginForm', 'legacy')

    const credentials = ref([])
    const credentialIdToRevoke = ref(null)
    const isRegistering = ref(false)
    const isFetching = ref(false)
    const isCancelling = ref(false)
    const showPasswordConfirmation = ref(false)
    const action = ref('')
    const actions = {
        register,
        revokeCredential,
        generateRecoveryCodes,
        revokeRecoveryCodes
    }

    // Signing in with a recovery code (or recovering by email) is a proof strong enough
    // to skip the password confirmation, until the backend says the confirmation has expired
    const isRecoverySession = ref(route.query.recovery == '1')
    const remainingCodes = ref(null)
    const newCodes = ref([])
    const isGeneratingCodes = ref(false)
    // Whether the user has copied or downloaded the codes that have just been generated
    const codesBackedUp = ref(false)
    const hasUnsavedCodes = computed(() => newCodes.value.length > 0 && ! codesBackedUp.value)
    const recoveryRequest = ref({ pending: false, available_at: null })
    let isRevertingPreference = false
    let isAutoGeneratingCodes = false

    // Administrators keep WebAuthn when authentication is restricted to SSO only
    const isDisabled = computed(() => {
        return (appSettings.enableSso && appSettings.useSsoOnly && ! user.isAdmin) || user.authenticated_by_proxy || (appSettings.enableSso && !appSettings.useSsoOnly && !user.emailVerificationSatisfied)
    })
    
    onMounted(() => {
        window.addEventListener('beforeunload', warnBeforeUnload)

        if (!isDisabled.value) {
            fetchStatus().then(generateCodesForFirstDevice)
        }
    })

    onBeforeUnmount(() => {
        window.removeEventListener('beforeunload', warnBeforeUnload)
    })

    /**
     * Ask the browser to confirm when the page is closed while freshly generated codes were not saved
     */
    function warnBeforeUnload(event) {
        if (hasUnsavedCodes.value) {
            event.preventDefault()
        }
    }

    /**
     * Generate the first set of recovery codes right after the first security device has been registered
     */
    function generateCodesForFirstDevice() {
        if (route.query.firstDevice != '1') {
            return
        }

        // The flag must not survive a page refresh
        router.replace({ name: route.name, query: { ...route.query, firstDevice: undefined } })

        if (credentials.value.length > 0 && remainingCodes.value === 0) {
            isAutoGeneratingCodes = true
            generateRecoveryCodes()
        }
    }

    watch(() => user.preferences.useWebauthnOnly, (value, oldValue) => {
        if (isRevertingPreference) {
            isRevertingPreference = false
            return
        }

        userService.updatePreference('useWebauthnOnly', value, {returnError: true}).then(response => {
            notify.success({ text: t('notification.setting_saved') })
        })
        .catch(error => {
            // The backend refuses to restrict the account without recovery codes
            isRevertingPreference = true
            user.preferences.useWebauthnOnly = oldValue

            if (error.response?.status === 422) {
                notify.alert({ text: error.response.data.message })
            }
            else {
                errorHandler.show(error)
            }
        })
    })

    /**
     * Cancel the account recovery requested by email
     */
    function cancelRecoveryRequest() {
        isCancelling.value = true

        userService.cancelRecoveryRequest().then(() => {
            recoveryRequest.value = { pending: false, available_at: null }
            notify.success({ text: t('message.webauthn_recovery_cancelled') })
        })
        .finally(() => {
            isCancelling.value = false
        })
    }

    /**
     * Generate a new set of recovery codes. The codes are displayed only once.
     */
    function generateRecoveryCodes() {
        if (remainingCodes.value > 0 && ! confirm(t('confirmation.regenerate_recovery_codes'))) {
            return
        }

        isGeneratingCodes.value = true

        const isAuto = isAutoGeneratingCodes
        isAutoGeneratingCodes = false

        userService.generateRecoveryCodes({returnError: true}).then(response => {
            newCodes.value = response.data.codes
            remainingCodes.value = response.data.codes.length
            codesBackedUp.value = false
        })
        .catch(error => {
            if (error.response?.status === 423) {
                isRecoverySession.value = false

                if (isAuto) {
                    // The password confirmation has expired since the registration: ask it again
                    action.value = 'generateRecoveryCodes'
                    showPasswordConfirmation.value = true
                }
                else {
                    notify.alert({ text: t('notification.password_confirmation_has_expired') })
                }
            }
            else if (error.response?.status === 422) {
                notify.alert({ text: error.response.data.message })
            }
            else {
                errorHandler.show(error)
            }
        })
        .finally(() => {
            isGeneratingCodes.value = false
        })
    }

    /**
     * Revoke all the recovery codes
     */
    function revokeRecoveryCodes() {
        if (! confirm(t('confirmation.revoke_recovery_codes'))) {
            return
        }

        userService.revokeRecoveryCodes({returnError: true}).then(() => {
            remainingCodes.value = 0
            newCodes.value = []

            // The account cannot stay restricted to security devices without any recovery code
            if (user.preferences.useWebauthnOnly) {
                isRevertingPreference = true
                user.preferences.useWebauthnOnly = false
            }

            notify.success({ text: t('notification.recovery_codes_revoked') })
        })
        .catch(error => {
            if (error.response?.status === 423) {
                isRecoverySession.value = false
                notify.alert({ text: t('notification.password_confirmation_has_expired') })
            }
            else {
                errorHandler.show(error)
            }
        })
    }

    /**
     * Copy the new recovery codes to the clipboard
     */
    function copyRecoveryCodes() {
        codesBackedUp.value = true
        copy(newCodes.value.join('\n'))
        notify.success({ text: t('notification.copied_to_clipboard') })
    }

    /**
     * Download the new recovery codes as a text file
     */
    function downloadRecoveryCodes() {
        codesBackedUp.value = true
        const url = URL.createObjectURL(new Blob([newCodes.value.join('\n') + '\n'], { type: 'text/plain' }))
        const link = document.createElement('a')

        link.href = url
        link.download = '2fauth-recovery-codes.txt'
        link.click()
        URL.revokeObjectURL(url)
    }

    /**
     * Register a new security device
     */
    function register() {
        if (isDisabled.value == true) {
            notify.warn({text: t('error.unsupported_with_reverseproxy') })
            return false
        }

        isRegistering.value = true

        webauthnService.register().then((response) => {
            // The edit page gives the flags back when the user comes back here
            const query = {}

            if (credentials.value.length === 0) {
                query.firstDevice = 1
            }
            if (isRecoverySession.value) {
                query.recovery = 1
            }

            router.push({ name: 'settings.webauthn.editCredential', params: { credentialId: JSON.parse(response.config.data).id }, query })
        })
        .catch(error => {
            if ('webauthn' in error) {
                if (error.name == 'is-warning') {
                    notify.warn({ text: t(error.message) })
                }
                else notify.alert({ text: t(error.message) })
            }
            else if (error.response?.status === 422) {
                notify.alert({ text: error.response.data.message })
            }
            else if (error.response?.status === 423) {
                isRecoverySession.value = false
                notify.alert({ text: t('notification.password_confirmation_has_expired') })
            }
            else {
                errorHandler.show(error)
            }
        })
        .finally(() => {
            isRegistering.value = false
        })
    }

    /**
     * revoke a credential
     */
    function revokeCredential() {
        if(confirm(t('confirmation.revoke_device'))) {
            userService.revokeWebauthnDevice(credentialIdToRevoke.value, {returnError: true}).then(response => {
                // Remove the revoked credential from the collection
                credentials.value = credentials.value.filter(a => a.id !== credentialIdToRevoke.value)

                // Then we disable the useWebauthnOnly preference which is relevant
                // only when at least one device is registered
                if (credentials.value.length == 0) {
                    isRevertingPreference = user.preferences.useWebauthnOnly == true
                    user.preferences.useWebauthnOnly = false
                    remainingCodes.value = 0
                    newCodes.value = []
                }

                notify.success({ text: t('notification.device_revoked') })
            })
            .catch(error => {
                if (error.response?.status === 423) {
                    isRecoverySession.value = false
                    notify.alert({ text: t('notification.password_confirmation_has_expired') })
                }
                else {
                    errorHandler.show(error)
                }
            })
        }
    }

    /**
     * Always display a printable name
     */
    function displayName(credential) {
        return credential.alias ? credential.alias : t('label.my_device') + ' (#' + credential.id.substring(0, 10) + ')'
    }

    /**
     * Get the devices, the recovery codes count and the pending recovery request from backend
     */
    function fetchStatus() {
        isFetching.value = true

        return userService.getWebauthnStatus({returnError: true})
        .then(response => {
            credentials.value = response.data.credentials
            remainingCodes.value = response.data.recovery_codes.remaining
            recoveryRequest.value = response.data.recovery_request
        })
        .catch(error => {
            if( error.response.status === 403 ) {
                // The backend returns a 403 response if the user is authenticated by a reverse proxy
                // or if SSO only is enabled.
                // The form is already disabled (see isDisabled) so we do nothing more here
            }
            else {
                errorHandler.show(error)
            }
        })
        .finally(() => {
            isFetching.value = false
        })
    }

    /**
     * Updates the active login form on local storage
     */
    async function setActiveLoginForm() {
        activeLoginForm.value = 'webauthn'
    }

    /**
     * trigger a method ater confirmation
     */
    function act() {
        showPasswordConfirmation.value = false
        actions[action.value]()
    }

    /**
     * trigger a password confirmation for passkey registration
     */
    function triggerConfirmForRegistration() {
        triggerAfterConfirmation('register')
    }
    
    /**
     * trigger a password confirmation for recovery codes generation
     */
    function triggerConfirmForCodes() {
        triggerAfterConfirmation('generateRecoveryCodes')
    }

    /**
     * trigger a password confirmation for recovery codes revocation
     */
    function triggerConfirmForCodesRevocation() {
        triggerAfterConfirmation('revokeRecoveryCodes')
    }

    /**
     * trigger a password confirmation for passkey deletion
     */
    function triggerConfirmForRevocation(credentialId) {
        credentialIdToRevoke.value = credentialId
        triggerAfterConfirmation('revokeCredential')
    }

    /**
     * Run the action right away or after a password confirmation when the account requires it
     */
    async function triggerAfterConfirmation(actionName) {
        if (await isPasswordConfirmationRequired()) {
            action.value = actionName
            showPasswordConfirmation.value = true
        }
        else {
            actions[actionName]()
        }
    }

    /**
     * Ask the backend whether the last password confirmation has expired
     */
    async function isPasswordConfirmationRequired() {
        if (! user.requiresPasswordConfirmation || isRecoverySession.value) {
            return false
        }

        try {
            const { data } = await userService.getPasswordConfirmationStatus({ returnError: true })

            return data.required
        }
        catch {
            return true
        }
    }

    onBeforeRouteLeave((to) => {
        if (hasUnsavedCodes.value && ! confirm(t('confirmation.leave_without_saving_recovery_codes'))) {
            return false
        }

        if (! to.name.startsWith('settings.')) {
            notify.clear()
        }
    })
</script>

<template>
    <StackLayout>
        <template #header>
            <TabBar :tabs="tabs" :active-tab="'settings.webauthn.devices'" @tab-selected="(to) => router.push({ name: to })" />
        </template>
        <template #content>
            <FormWrapper>
            <UseColorMode v-slot="{ mode }">
                <template v-if="isDisabled">
                    <div v-if="user.oauth_provider" class="notification is-warning has-text-centered">
                        {{ $t('message.sso_only_x_settings_are_disabled', { auth_method: 'WebAuthn' }) }}
                    </div>
                    <div v-else-if="user.authenticated_by_proxy" class="notification is-warning has-text-centered">
                        {{ $t('message.auth_handled_by_proxy') + ' ' + $t('message.manage_auth_at_proxy_level') }}
                    </div>
                    <UnverifiedBlock v-else />
                </template>
                <div v-if="isRecoverySession && credentials.length === 0 && ! isFetching" class="notification is-info">
                    {{ $t('message.recovery_register_a_new_device') }}
                </div>
                <div v-if="recoveryRequest.pending" class="notification is-warning has-text-centered is-size-7-mobile">
                    <span class="is-block mb-2">{{ $t('message.webauthn_recovery_pending', { date: new Date(recoveryRequest.available_at).toLocaleString() }) }}</span>
                    <div class="buttons is-centered">
                        <VueButton id="btnCancelRecovery" nativeType="button" :color="'is-dark is-small'" :isLoading="isCancelling" @click="cancelRecoveryRequest">
                            {{ $t('label.cancel_recovery') }}
                        </VueButton>
                    </div>
                </div>
                <h4 class="title is-4">{{ $t('heading.security_devices') }}</h4>
                <div class="is-size-7-mobile">
                    {{ $t('message.security_devices_legend')}}
                </div>
                <div class="mt-3">
                    <a tabindex="0" class="is-link" @click="triggerConfirmForRegistration" @keyup.enter="triggerConfirmForRegistration">
                        <LucideLoaderCircle v-if="isRegistering" class="spinning" />
                        <LucideCirclePlus v-else />
                        &nbsp;{{ $t('link.register_a_new_device')}}
                    </a>
                </div>
                <!-- credentials list -->
                <div v-if="credentials.length > 0" class="field">
                    <div v-for="credential in credentials" :key="credential.id" class="group-item is-size-5 is-size-6-mobile">
                        {{ displayName(credential) }}
                        <!-- revoke link -->
                        <button type="button" class="button tag is-pulled-right" :class="mode === 'dark' ? 'is-dark':'is-white'" @click="triggerConfirmForRevocation(credential.id)" :title="$t('tooltip.revoke')">
                            {{ $t('label.revoke') }}
                        </button>
                    </div>
                    <div class="mt-2 is-size-7 is-pulled-right">
                        {{ $t('message.revoking_a_device_is_permanent')}}
                    </div>
                </div>
                <Spinner :isVisible="isFetching && credentials.length === 0" type="list-loading" />
                <div v-if="credentials.length > 0 && user.oauth_provider && user.email" class="is-size-7-mobile mt-6 is-clear-both">
                    <span class="is-block">{{ $t('message.sso_use_this_email_to_sign_in') }}</span>
                    <span class="is-block my-2 is-size-6-mobile has-text-link" >{{ user.email }}</span>
                    <span class="is-block">{{ $t('message.sso_email_is_provided_by_sso_provider') }}</span>
                </div>
                <template v-if="credentials.length > 0 && ! isDisabled">
                    <h4 class="title is-4 pt-6">{{ $t('heading.recovery_codes') }}</h4>
                    <div class="is-size-7-mobile">
                        {{ $t('message.recovery_codes_legend') }}
                    </div>
                    <!-- freshly generated codes -->
                    <div v-if="newCodes.length > 0" class="field">
                        <div class="group-item is-size-5 is-size-6-mobile">
                            <LucideCheck class="mr-1 has-text-success inline" />{{ $t('label.new_recovery_codes') }}
                            <div class="tags is-pulled-right">
                                <button type="button" class="button tag" :class="mode === 'dark' ? 'is-dark':'is-white'" @click="triggerConfirmForCodesRevocation" :title="$t('tooltip.revoke')">
                                    {{ $t('label.revoke') }}
                                </button>
                            </div>
                            <!-- warning msg -->
                            <span class="is-size-7-mobile is-size-6 my-3">
                                {{ $t('message.recovery_codes_save_them_now') }}
                            </span>
                            <!-- codes -->
                            <span v-for="code in newCodes" :key="code" class="pat is-block is-family-monospace is-size-6 is-size-7-mobile has-text-success">
                                {{ code }}
                            </span>
                        </div>
                        <div class="tags mt-2">
                            <button type="button" class="button tag" :class="mode != 'dark' ? 'is-link' : 'is-white'" @click.stop="copyRecoveryCodes">
                                {{ $t('label.copy') }}
                            </button>
                            <button type="button" class="button tag" :class="mode != 'dark' ? 'is-link' : 'is-white'" @click.stop="downloadRecoveryCodes">
                                {{ $t('label.download') }}
                            </button>
                        </div>
                    </div>
                    <template v-else-if="remainingCodes === 0">
                        <div class="mt-3">
                            <a tabindex="0" class="is-link" @click="triggerConfirmForCodes" @keyup.enter="triggerConfirmForCodes">
                                <LucideLoaderCircle v-if="isGeneratingCodes" class="spinning" />
                                <LucideCirclePlus v-else />
                                &nbsp;{{ remainingCodes > 0 ? $t('link.regenerate_recovery_codes') : $t('link.generate_recovery_codes') }}
                            </a>
                        </div>
                        <div class="notification is-warning mt-5 mb-0 is-size-7-mobile">
                            {{ $t('message.no_recovery_codes_generate_some') }}
                        </div>
                    </template>
                    <div v-else-if="remainingCodes > 0" class="field">
                        <div class="group-item is-size-5 is-size-6-mobile mt-1">
                            {{ $t('message.recovery_codes_remaining', { count: remainingCodes }) }}
                            <!-- revoke link -->
                            <button type="button" class="button tag is-pulled-right" :class="mode === 'dark' ? 'is-dark':'is-white'" @click="triggerConfirmForCodesRevocation" :title="$t('tooltip.revoke')">
                                {{ $t('label.revoke') }}
                            </button>
                        </div>
                    </div>
                </template>
                <h4 class="title is-4 pt-6">{{ $t('heading.options') }}</h4>
                <div class="field">
                    {{ $t('message.need_a_security_device_to_enable_options')}}
                </div>
                <form>
                    <!-- use webauthn only -->
                    <FormCheckbox
                        v-model="user.preferences.useWebauthnOnly"
                        @update:model-value="val => setActiveLoginForm()"
                        fieldName="useWebauthnOnly"
                        label="field.use_webauthn_only"
                        help="field.use_webauthn_only.help"
                        :isDisabled="isDisabled || credentials.length === 0 || (! user.preferences.useWebauthnOnly && ! remainingCodes)"
                    />
                    <p v-if="credentials.length > 0 && ! user.preferences.useWebauthnOnly && ! remainingCodes" class="help">{{ $t('message.generate_recovery_codes_to_enable_option') }}</p>
                    <p class="help">{{ $t('field.use_webauthn_only.help_bis') }}</p>
                    <p class="help mt-3">{{ $t('field.use_webauthn_only.help_ter') }}</p>
                </form>
            </UseColorMode>
            </FormWrapper>
        </template>
        <template #footer>
            <VueFooter>
                <template #default>
                    <NavigationButton action="close" @closed="router.push({ name: returnTo })" :current-page-title="$t('title.settings.webauthn.devices')" />
                </template>
            </VueFooter>
        </template>
    </StackLayout>
    <!-- confirm password modal -->
    <ConfirmPassword @confirmed="act" v-model:is-active="showPasswordConfirmation">
    </ConfirmPassword>
</template>