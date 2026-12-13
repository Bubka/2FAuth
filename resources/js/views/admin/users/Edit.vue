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

    const props = defineProps({
        userId: [Number, String]
    })

    const managedUser = ref(null)
    const ssoForm = reactive(new Form({
        oauth_id : '',
    }))

    onMounted(async () => {
        userService.getById(props.userId, { returnError: true })
        .then(response => {
            // Only non-administrator SSO accounts can be edited from the admin panel
            if (! response.data.info.oauth_provider || response.data.info.is_admin) {
                router.replace({ name: 'admin.manageUser', params: { userId: props.userId } })
                return
            }

            managedUser.value = response.data
            bus.username = managedUser.value.info.name
            ssoForm.oauth_id = managedUser.value.info.oauth_id
        })
        .catch(error => {
            errorHandler.show(error)
        })
    })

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
            <FormWrapper v-if="managedUser" title="heading.edit_sso_account">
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
