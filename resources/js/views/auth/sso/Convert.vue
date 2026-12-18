<script setup>
    import Form from '@/components/formElements/Form'
    import { useAppSettingsStore } from '@/stores/appSettings'
    import { useNotify } from '@2fauth/ui'
    import { useErrorHandler } from '@2fauth/stores'

    const errorHandler = useErrorHandler()
    const notify = useNotify()
    const appSettings = useAppSettingsStore()
    const router = useRouter()
    const route = useRoute()

    const isPending = ref(true)
    const form = reactive(new Form({
        token: route.query.token,
        current_email: route.query.email,
        email: route.query.placeholder ? '' : route.query.email,
        password: '',
        password_confirmation: '',
    }))

    /**
     * Submits the conversion to the backend
     */
    function convert() {
        form.password_confirmation = form.password

        form.post('/user/sso/convert', {returnError: true})
        .then(response => {
            form.password = ''
            form.password_confirmation = ''
            isPending.value = false
            notify.success({ text: response.data.message, duration: -1 })
        })
        .catch(error => {
            if( error.response.status !== 422 ) {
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
            <FormWrapper title="heading.convert_to_local_account">
                <p v-if="isPending" class="block">{{ $t('message.convert_to_local_account_help') }}</p>
                <p v-if="isPending" class="block">{{ $t('message.convert_to_local_account_warning') }}</p>
                <form @submit.prevent="convert" @keydown="form.onKeydown($event)">
                    <FormField v-model="form.email" :isDisabled="!isPending" fieldName="email" :errorMessage="form.errors.get('email')" label="field.email" autofocus />
                    <FormPasswordField v-model="form.password" fieldName="password" :errorMessage="form.errors.get('password')" autocomplete="new-password" :showRules="true" :enforceRules="appSettings.enforceStrongPasswords" label="field.password" />
                    <FormFieldError v-if="form.errors.get('token') != undefined" :error="form.errors.get('token')" :field="form.token" />
                    <FormButtons
                        v-if="isPending"
                        :submitId="'btnConvertAccount'"
                        :isBusy="form.isBusy"
                        submitLabel="label.convert_account"
                        :showCancelButton="true"
                        @cancel="router.push({ name: 'login' })" />
                    <RouterLink v-if="!isPending" id="btnContinue" :to="{ name: 'accounts' }" class="button is-link">{{ $t('link.continue') }}</RouterLink>
                </form>
            </FormWrapper>
        </template>
        <template #footer>
            <VueFooter />
        </template>
    </StackLayout>
</template>
