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
    import { LucideCirclePlus, LucideLoaderCircle } from '@lucide/vue'
    import ConfirmPassword from '@/components/ConfirmPassword.vue'

    const errorHandler = useErrorHandler()
    const { t } = useI18n()
    const $2fauth = inject('2fauth')
    const user = useUserStore()
    const appSettings = useAppSettingsStore()
    const notify = useNotify()
    const router = useRouter()
    const returnTo = useStorage($2fauth.prefix + 'returnTo', 'accounts')
    const activeLoginForm = useStorage($2fauth.prefix + 'activeLoginForm', 'legacy')

    const credentials = ref([])
    const credentialIdToRevoke = ref(null)
    const isRegistering = ref(false)
    const isFetching = ref(false)
    const showPasswordConfirmation = ref(false)
    const action = ref('')
    const actions = {
        register,
        revokeCredential
    }

    // Administrators keep WebAuthn when authentication is restricted to SSO only
    const isDisabled = computed(() => {
        return (appSettings.enableSso && appSettings.useSsoOnly && ! user.isAdmin) || user.authenticated_by_proxy || (appSettings.enableSso && !appSettings.useSsoOnly && !user.emailVerificationSatisfied)
    })
    
    onMounted(() => {
        if (!isDisabled.value) {
            fetchCredentials()
        }
    })

    watch(() => user.preferences.useWebauthnOnly, () => {
        userService.updatePreference('useWebauthnOnly', user.preferences.useWebauthnOnly).then(response => {
            notify.success({ text: t('notification.setting_saved') })
        })
    })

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
            router.push({ name: 'settings.webauthn.editCredential', params: { credentialId: JSON.parse(response.config.data).id } })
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
                    user.preferences.useWebauthnOnly = false
                }

                notify.success({ text: t('notification.device_revoked') })
            })
            .catch(error => {
                if (error.response?.status === 423) {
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
     * Get all credentials from backend
     */
    function fetchCredentials() {
        isFetching.value = true

        userService.getWebauthnDevices({returnError: true})
        .then(response => {
            credentials.value = response.data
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
     * trigger a password confirmation for passkey deletion
     */
    function triggerConfirmForRevocation(credentialId) {
        credentialIdToRevoke.value = credentialId
        triggerAfterConfirmation('revokeCredential')
    }

    /**
     * Run the action right away or after a password confirmation when the account requires it
     */
    function triggerAfterConfirmation(actionName) {
        if (user.requiresPasswordConfirmation) {
            action.value = actionName
            showPasswordConfirmation.value = true
        }
        else {
            actions[actionName]()
        }
    }

    onBeforeRouteLeave((to) => {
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
                        :isDisabled="isDisabled || credentials.length === 0"
                    />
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