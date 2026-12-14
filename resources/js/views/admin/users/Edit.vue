<script setup>
    import Form from '@/components/formElements/Form'
    import userService from '@/services/userService'
    import { useNotify } from '@2fauth/ui'
    import { useErrorHandler } from '@2fauth/stores'
    import { useBusStore } from '@/stores/bus'
    import { useI18n } from 'vue-i18n'

    const { t } = useI18n()
    const notify = useNotify()
    const errorHandler = useErrorHandler()
    const router = useRouter()
    const bus = useBusStore()
    const $2fauth = inject('2fauth')

    const props = defineProps({
        userId: [Number, String]
    })

    const managedUser = ref(null)
    const ssoForm = reactive(new Form({
        oauth_id : '',
    }))
    const emailForm = reactive(new Form({
        email : '',
    }))

    // What can be edited depends on the kind of account:
    // - the external account ID of SSO accounts
    // - the email address of local accounts (not when authentication is delegated to a reverse proxy)
    // Administrators are never editable from here.
    const editedField = computed(() => {
        if (! managedUser.value || managedUser.value.info.is_admin) {
            return null
        }

        if (managedUser.value.info.oauth_provider) {
            return 'oauth_id'
        }

        return $2fauth.config.proxyAuth ? null : 'email'
    })

    onMounted(async () => {
        userService.getById(props.userId, { returnError: true })
        .then(response => {
            managedUser.value = response.data

            if (! editedField.value) {
                managedUser.value = null
                router.replace({ name: 'admin.manageUser', params: { userId: props.userId } })
                return
            }

            bus.username = managedUser.value.info.name
            ssoForm.oauth_id = managedUser.value.info.oauth_id
            emailForm.email = managedUser.value.info.email
        })
        .catch(error => {
            errorHandler.show(error)
        })
    })

    /**
     * Saves the email address of the user. When the email verification is enforced, the address
     * is not replaced until the user confirms the change (unless only the letter case changes).
     */
    function updateEmail() {
        emailForm.patch('/api/v1/users/' + props.userId + '/email', { returnError: true })
        .then(response => {
            // A verification link is sent when the address is not only normalized (letter case) and verification is enforced
            const isVerificationSent = $2fauth.config.emailVerificationEnforced
                && response.data.info.email.toLowerCase() !== managedUser.value.info.email.toLowerCase()

            notify.success({
                text: isVerificationSent
                    ? t('notification.user_email_updated_verification_sent', { email: response.data.info.email })
                    : t('notification.user_email_updated')
            })
            router.push({ name: 'admin.manageUser', params: { userId: props.userId } })
        })
        .catch(error => {
            if (error.response.status === 400) {
                notify.alert({ text: error.response.data.reason })
            }
            else if (error.response.status === 424) {
                // The address is replaced but the link could not be sent: the user can ask for a new one
                notify.alert({ text: error.response.data.message })
                router.push({ name: 'admin.manageUser', params: { userId: props.userId } })
            }
            else if (error.response.status !== 422) {
                errorHandler.show(error)
            }
        })
    }

    /**
     * Saves the external account ID of the user
     */
    function updateSsoId() {
        ssoForm.patch('/api/v1/users/' + props.userId + '/sso-id', { returnError: true })
        .then(() => {
            notify.success({ text: t('notification.sso_id_updated') })
            router.push({ name: 'admin.manageUser', params: { userId: props.userId } })
        })
        .catch(error => {
            if (error.response.status === 400) {
                notify.alert({ text: error.response.data.reason })
            }
            else if (error.response.status !== 422) {
                errorHandler.show(error)
            }
        })
    }
</script>

<template>
    <StackLayout>
        <template #content>
            <!-- email address -->
            <FormWrapper v-if="managedUser && editedField === 'email'" title="heading.edit_account_email">
                <p class="block" v-if="$2fauth.config.emailVerificationEnforced">{{ $t('message.admin_email_edit_enforced') }}</p>
                <form @submit.prevent="updateEmail" @keydown="emailForm.onKeydown($event)">
                    <FormField :modelValue="managedUser.info.name" :isDisabled="true" fieldName="name" label="field.name" />
                    <FormField v-model="emailForm.email" fieldName="email" :errorMessage="emailForm.errors.get('email')" inputType="email" label="field.email" :maxLength="191" autofocus />
                    <FormButtons :isBusy="emailForm.isBusy" :isDisabled="emailForm.isDisabled" :showCancelButton="true" @cancel="router.push({ name: 'admin.manageUser', params: { userId: props.userId } })" submitLabel="label.save" submitId="btnUpdateEmail" />
                </form>
            </FormWrapper>
            <!-- external account ID -->
            <FormWrapper v-else-if="managedUser && editedField === 'oauth_id'" title="heading.edit_sso_account">
                <p class="block">{{ $t('message.sso_id_edit_help') }}</p>
                <p class="block is-left-bordered-danger">{{ $t('message.sso_id_edit_warning') }}</p>
                <form @submit.prevent="updateSsoId" @keydown="ssoForm.onKeydown($event)">
                    <FormField :modelValue="managedUser.info.name" :isDisabled="true" fieldName="name" label="field.name" />
                    <FormField :modelValue="managedUser.info.oauth_provider" :isDisabled="true" fieldName="oauth_provider" label="field.sso_provider" />
                    <FormField v-model="ssoForm.oauth_id" fieldName="oauth_id" :errorMessage="ssoForm.errors.get('oauth_id')" inputType="text" label="field.oauth_id" help="field.oauth_id.help" :maxLength="200" autofocus />
                    <FormButtons :isBusy="ssoForm.isBusy" :isDisabled="ssoForm.isDisabled" :showCancelButton="true" @cancel="router.push({ name: 'admin.manageUser', params: { userId: props.userId } })" submitLabel="label.save" submitId="btnUpdateSsoId" />
                </form>
            </FormWrapper>
        </template>
        <template #footer>
            <VueFooter />
        </template>
    </StackLayout>
</template>
