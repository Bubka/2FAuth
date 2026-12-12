<script setup>
    import Form from '@/components/formElements/Form'
    import { useNotify } from '@2fauth/ui'
    import { useI18n } from 'vue-i18n'
    import { useErrorHandler } from '@2fauth/stores'

    const errorHandler = useErrorHandler()
    const { t } = useI18n()
    const $2fauth = inject('2fauth')
    const notify = useNotify()
    const router = useRouter()
    const route = useRoute()
    const showWebauthnForm = useStorage($2fauth.prefix + 'showWebauthnForm', false)
    
    const form = reactive(new Form({
        email : route.query.email,
        password : '',
        token: route.query.token,
        revokeAll: false,
    }))

    /**
     * Submits the recovery to the backend
     */
    function recover(e) {
        notify.clear()
        
        // The form helper swallows the 422 responses, but the details of the response are needed here
        // (the date from which the recovery link can be used), so the request is sent directly.
        form.startProcessing()

        form.axios.post('/webauthn/recover', form.data(), {returnError: true})
        .then(response => {
            form.finishProcessing()
            showWebauthnForm.value = false
            router.push({ name: 'settings.webauthn.devices', query: { recovery: 1 } })
        })
        .catch(error => {
            form.finishProcessing()

            if ( error.response?.status === 401 ) {
                notify.alert({ text: t('notification.authentication_failed'), duration:-1 })
            }
            else if (error.response?.status === 422) {
                form.errors.set(form.extractErrors(error.response))

                const availableAt = error.response.data.available_at

                if (availableAt) {
                    notify.alert({ text: t('message.webauthn_recovery_available_from', { date: new Date(availableAt).toLocaleString() }), duration:-1 })
                }
                else if (error.response.data.errors?.token || error.response.data.errors?.email) {
                    // The link is the only thing the user can act on, those fields are not displayed in the form
                    notify.alert({ text: error.response.data.message, duration:-1 })
                }
            }
            else  {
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
            <FormWrapper title="heading.account_recovery" punchline="message.recover_account_instructions" >
                <div>
                    <form @submit.prevent="recover" @keydown="form.onKeydown($event)">
                        <FormCheckbox v-model="form.revokeAll" fieldName="revokeAll" label="field.disable_all_security_devices" help="field.disable_all_security_devices.help" />
                        <FormPasswordField v-model="form.password" fieldName="password" :errorMessage="form.errors.get('password')" autocomplete="current-password" :showRules="false" label="field.current_password" help="field.current_password.help" />
                        <FormButtons
                            :submitId="'btnRecover'"
                            :isBusy="form.isBusy"
                            :isDisabled="form.isDisabled"
                            submitLabel="label.continue"
                            :showCancelButton="true"
                            @cancel="router.push({ name: 'login' })" />
                    </form>
                </div>
            </FormWrapper>
        </template>
        <template #footer>
            <VueFooter />
        </template>
    </StackLayout>
</template>
