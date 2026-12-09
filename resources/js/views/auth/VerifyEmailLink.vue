<script setup>
    import Form from '@/components/formElements/Form'
    import { useNotify } from '@2fauth/ui'
    import { useUserStore } from '@/stores/user'
    import { useErrorHandler } from '@2fauth/stores'
    import { useI18n } from 'vue-i18n'
import { VueButton } from '@2fauth/formcontrols'

    const errorHandler = useErrorHandler()
    const { t } = useI18n()
    const notify = useNotify()
    const router = useRouter()
    const route = useRoute()
    const user = useUserStore()

    const isLinkInvalid = ref(false)
    const isResendSuccessful = ref(false)
    const form = reactive(new Form())
    const resendForm = reactive(new Form())
    const notificationText = ref('')

    /**
     * Submits the verification to the backend. The signature carried by the query string
     * of the link is what authorizes the request, no session is needed.
     */
    function verify() {
        notify.clear()

        form.post('/user/email/verify/' + route.params.id + '/' + route.params.hash, {
            params: route.query,
            returnError: true,
        })
        .then(() => {
            // The page may be opened from a session already loaded in the store
            if (user.isAuthenticated && String(user.id) === String(route.params.id)) {
                user.emailVerificationSatisfied = true
            }

            router.push({ name: 'verified' })
        })
        .catch(error => {
            if (error.response.status === 403) {
                isLinkInvalid.value = true
                notificationText.value = t('error.invalid_or_expired_link')
            }
            else if (error.response.status === 429) {
                notify.alert({ text: error.response.data.message })
            }
            else {
                errorHandler.show(error)
            }
        })
    }

    /**
     * Submits the new link request to the backend
     */
    function resendVerificationLink() {
        notify.clear()

        resendForm.post('/user/email/verify/' + route.params.id + '/' + route.params.hash + '/resend', {returnError: true})
        .then(() => {
            isLinkInvalid.value = false
            // The answer is the same whatever the link designates
            isResendSuccessful.value = true
            notificationText.value = t('notification.new_verification_link_requested')
        })
        .catch(error => {
            if (error.response.status === 429) {
                notify.alert({ text: error.response.data.message })
            }
            else {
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
            <FormWrapper title="heading.verify_your_email_address">
                <!-- invalid, expired or outdated link -->
                <div v-if="isLinkInvalid">
                    <p class="block has-text-danger">{{ notificationText }}</p>
                    <form @submit.prevent="resendVerificationLink" @keydown="resendForm.onKeydown($event)">
                        <FormButtons
                            :submitId="'btnResendLink'"
                            :isBusy="resendForm.isBusy"
                            submitLabel="label.resend_verification_email"
                            cancelLabel="label.sign_in"
                            :showCancelButton="true"
                            @cancel="router.push({ name: 'login' })" />
                    </form>
                </div>
                <!-- resend successful link -->
                <div v-else-if="isResendSuccessful">
                    <p class="block">{{ notificationText }}</p>
                    <VueButton :label="t('label.sign_in')" @click="router.push({ name: 'login' })" />
                </div>
                <!-- verification form -->
                <div v-else>
                    <p class="block">{{ $t('message.verify_email_link_instructions') }}</p>
                    <form @submit.prevent="verify" @keydown="form.onKeydown($event)">
                        <FormButtons
                            :submitId="'btnVerifyEmail'"
                            :isBusy="form.isBusy"
                            :isDisabled="form.isDisabled"
                            submitLabel="label.verify_email_address"
                            :showCancelButton="false" />
                    </form>
                </div>
            </FormWrapper>
        </template>
        <template #footer>
            <VueFooter />
        </template>
    </StackLayout>
</template>
