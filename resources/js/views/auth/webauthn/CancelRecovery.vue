<script setup>
    import Form from '@/components/formElements/Form'
    import { useNotify } from '@2fauth/ui'
    import { useErrorHandler } from '@2fauth/stores'

    const errorHandler = useErrorHandler()
    const notify = useNotify()
    const router = useRouter()
    const route = useRoute()

    const isDone = ref(false)

    const form = reactive(new Form({
        email: route.query.email,
        token: route.query.token,
    }))

    /**
     * Cancel the account recovery the link has been issued for
     */
    function cancelRecovery() {
        notify.clear()

        form.post('/webauthn/recover/cancel', {returnError: true}).then(response => {
            isDone.value = true
            notify.success({ text: response.data.message, duration: -1 })
        })
        .catch(error => {
            errorHandler.show(error)
        })
    }

    onBeforeRouteLeave(() => {
        notify.clear()
    })
</script>

<template>
    <StackLayout>
        <template #content>
            <FormWrapper title="heading.cancel_account_recovery" punchline="message.cancel_account_recovery_punchline">
                <form @submit.prevent="cancelRecovery">
                    <FormButtons
                        :submitId="'btnCancelRecovery'"
                        :isBusy="form.isBusy"
                        :isDisabled="isDone"
                        submitLabel="label.cancel_recovery"
                        :showCancelButton="true"
                        @cancel="router.push({ name: 'login' })" />
                </form>
            </FormWrapper>
        </template>
        <template #footer>
            <VueFooter />
        </template>
    </StackLayout>
</template>
