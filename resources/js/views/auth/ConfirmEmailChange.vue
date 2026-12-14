<script setup>
    import Form from '@/components/formElements/Form'
    import { useNotify } from '@2fauth/ui'
    import { useUserStore } from '@/stores/user'
    import { useErrorHandler } from '@2fauth/stores'
    import { useI18n } from 'vue-i18n'

    const errorHandler = useErrorHandler()
    const { t } = useI18n()
    const notify = useNotify()
    const router = useRouter()
    const route = useRoute()
    const user = useUserStore()

    const isPending = ref(true)
    const isLinkInvalid = ref(! route.query.token || ! user.pendingEmail)
    const rejectionMessage = ref(null)
    const form = reactive(new Form({
        token: route.query.token,
    }))

    /**
     * Submits the confirmation to the backend
     */
    function confirm() {
        notify.clear()

        form.post('/user/email-change/confirm', {returnError: true})
        .then(response => {
            user.$patch({
                email: response.data.email,
                emailVerificationSatisfied: true,
                pendingEmail: null,
            })
            isPending.value = false
            notify.success({ text: t('notification.email_change_confirmed') })
        })
        .catch(error => {
            if (error.response.status === 400) {
                isLinkInvalid.value = true
            }
            else if (error.response.status === 422) {
                // The request may have been cancelled by the backend (address taken in the meantime):
                // the profile is refreshed to get its actual state
                rejectionMessage.value = error.response.data.errors?.email?.[0] ?? error.response.data.message
                user.refreshProfile().catch(refreshError => {
                    errorHandler.show(refreshError)
                })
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
            <FormWrapper title="heading.confirm_email_change">
                <!-- the new address cannot be used -->
                <div v-if="rejectionMessage">
                    <p class="block has-text-danger">{{ rejectionMessage }}</p>
                    <RouterLink id="lnkAccountSettings" :to="{ name: 'settings.account' }" class="button is-link">{{ $t('link.go_to_account_settings') }}</RouterLink>
                </div>
                <!-- invalid, expired or replaced link -->
                <div v-else-if="isLinkInvalid">
                    <p class="block">{{ $t('message.email_change_link_invalid') }}</p>
                    <RouterLink id="lnkAccountSettings" :to="{ name: 'settings.account' }" class="button is-link">{{ $t('link.go_to_account_settings') }}</RouterLink>
                </div>
                <!-- confirmation done -->
                <div v-else-if="!isPending">
                    <p class="block">{{ $t('message.email_successfully_changed') }}</p>
                    <RouterLink id="btnContinue" :to="{ name: 'accounts' }" class="button is-link">{{ $t('link.continue') }}</RouterLink>
                </div>
                <!-- confirmation form -->
                <div v-else>
                    <p class="block">{{ $t('message.confirm_email_change_instructions') }}</p>
                    <p class="block">
                        <i18n-t keypath="message.email_change_from_x_to_y" tag="span">
                            <template v-slot:current>
                                <span class="has-text-info">{{ user.email }}</span>
                            </template>
                            <template v-slot:new>
                                <span class="has-text-info">{{ user.pendingEmail }}</span>
                            </template>
                        </i18n-t>
                    </p>
                    <form @submit.prevent="confirm" @keydown="form.onKeydown($event)">
                        <FormButtons
                            :submitId="'btnConfirmEmailChange'"
                            :isBusy="form.isBusy"
                            :isDisabled="form.isDisabled"
                            submitLabel="label.confirm_email_change"
                            :showCancelButton="true"
                            @cancel="router.push({ name: 'settings.account' })" />
                    </form>
                </div>
            </FormWrapper>
        </template>
        <template #footer>
            <VueFooter />
        </template>
    </StackLayout>
</template>
