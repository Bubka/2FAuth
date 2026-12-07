<script setup>
    import userService from '@/services/userService'
    import { useUserStore } from '@/stores/user'
    import { useNotify } from '@2fauth/ui'
    import { useI18n } from 'vue-i18n'
    import { useErrorHandler } from '@2fauth/stores'

    const errorHandler = useErrorHandler()
    const { t } = useI18n()
    const notify = useNotify()
    const user = useUserStore()
    const isBusy = ref(false)

    /**
     * Asks the backend for a new confirmation link, sent to the pending address
     */
    function resend() {
        notify.clear()
        isBusy.value = true

        userService.resendEmailChangeLink({returnError: true})
        .then(() => {
            notify.success({ text: t('notification.email_change_link_sent') })
        })
        .catch(error => {
            if (error.response.status === 404) {
                // The request does not exist anymore (confirmed or cancelled elsewhere):
                // the backend is the source of truth for the whole profile state
                user.refreshProfile().catch(refreshError => {
                    errorHandler.show(refreshError)
                })
            }
            else if (error.response.status === 424) {
                notify.alert({ text: error.response.data.message })
            }
            else {
                errorHandler.show(error)
            }
        })
        .finally(() => {
            isBusy.value = false
        })
    }

    /**
     * Cancels the pending email change
     */
    function cancel() {
        notify.clear()
        isBusy.value = true

        userService.cancelEmailChange({returnError: true})
        .then(() => {
            user.pendingEmail = null
            notify.success({ text: t('notification.email_change_cancelled') })
        })
        .catch(error => {
            errorHandler.show(error)
        })
        .finally(() => {
            isBusy.value = false
        })
    }
</script>

<template>
    <div class="notification is-warning has-text-centered">
        <i18n-t keypath="message.email_change_pending_x" tag="p" class="block">
            <template v-slot:email>
                <strong>{{ user.pendingEmail }}</strong>
            </template>
        </i18n-t>
        <div class="buttons is-centered">
            <VueButton id="btnResendEmailChangeLink" nativeType="button" :color="'is-dark'" :isLoading="isBusy" @click="resend">
                {{ $t('label.resend_confirmation_email') }}
            </VueButton>
            <VueButton id="btnCancelEmailChange" nativeType="button" :color="'is-warning'" :isLoading="isBusy" @click="cancel">
                {{ $t('label.cancel_email_change') }}
            </VueButton>
        </div>
    </div>
</template>
