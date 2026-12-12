<script setup>
    import Form from '@/components/formElements/Form'
    import { useUserStore } from '@/stores/user'
    import { useAppSettingsStore } from '@/stores/appSettings'
    import { useNotify } from '@2fauth/ui'
    import { useI18n } from 'vue-i18n'
    import { useErrorHandler } from '@2fauth/stores'

    const errorHandler = useErrorHandler()
    const { t } = useI18n()
    const router = useRouter()
    const user = useUserStore()
    const appSettings = useAppSettingsStore()
    const notify = useNotify()

    const form = reactive(new Form({
        email: '',
        recovery_code: '',
        revokeAll: false,
    }))

    /**
     * Sign in using a recovery code, then send the user to the security settings
     * to register a new security device
     */
    function signIn() {
        notify.clear()

        form.post('/webauthn/login/recovery-code', {returnError: true}).then(async (response) => {
            await user.loginAs({
                id: response.data.id,
                name: response.data.name,
                email: response.data.email,
                oauth_provider: response.data.oauth_provider,
                authenticated_by_proxy: false,
                preferences: response.data.preferences,
                isAdmin: response.data.is_admin,
                emailVerificationSatisfied: response.data.email_verification_satisfied,
                pendingEmail: response.data.pending_email,
            })

            for (const [key, value] of Object.entries(response?.data?.appSettings || {})) {
                appSettings[key] = value
            }

            router.push({ name: 'settings.webauthn.devices', query: { recovery: 1 } })
        })
        .catch(error => {
            if (error.response?.status === 401) {
                notify.alert({ text: t('notification.authentication_failed'), duration: 10000 })
            }
            else if (error.response?.status === 429) {
                notify.alert({ text: error.response.data.message, duration: 10000 })
            }
            else if (error.response?.status !== 422) {
                errorHandler.show(error)
            }
        })
    }

    onBeforeRouteLeave(() => {
        notify.clear()
    })
</script>

<template>
    <StackLayout>
        <template #content>
            <FormWrapper title="heading.recovery_code_login" punchline="message.recovery_code_login_punchline">
                <form id="frmRecoveryCodeLogin" @submit.prevent="signIn" @keydown="form.onKeydown($event)">
                    <FormField v-model="form.email" fieldName="email" :errorMessage="form.errors.get('email')" inputType="email" label="field.email" autofocus />
                    <FormField v-model="form.recovery_code" fieldName="recovery_code" :errorMessage="form.errors.get('recovery_code')" label="field.recovery_code" help="field.recovery_code.help" autocomplete="off" />
                    <FormCheckbox v-model="form.revokeAll" fieldName="revokeAll" label="field.disable_all_security_devices" help="field.disable_all_security_devices.help" />
                    <FormButtons
                        :submitId="'btnSignInWithRecoveryCode'"
                        :isBusy="form.isBusy"
                        submitLabel="label.sign_in"
                        :showCancelButton="false" />
                </form>
                <div class="nav-links">
                    <p>
                        {{ $t('message.no_more_recovery_codes') }}&nbsp;
                        <RouterLink id="lnkRecoverByEmail" :to="{ name: 'webauthn.lost' }" class="is-link">
                            {{ $t('link.recover_by_email') }}
                        </RouterLink>
                    </p>
                    <p>
                        {{ $t('message.no_more_code_needed') }}&nbsp;
                        <RouterLink id="lnkSignIn" :to="{ name: 'login' }" class="is-link">
                            {{ $t('link.regular_sign_in') }}
                        </RouterLink>
                    </p>
                </div>
            </FormWrapper>
        </template>
        <template #footer>
            <VueFooter />
        </template>
    </StackLayout>
</template>
