<script setup>
    import Form from '@/components/formElements/Form'
    import { useNotify } from '@2fauth/ui'
    import { useI18n } from 'vue-i18n'

    const { t } = useI18n()
    const router = useRouter()
    const route = useRoute()
    const notify = useNotify()
    const form = reactive(new Form({
        name: t('label.my_device')
    }))

    const props = defineProps({
        credentialId: {
            type: String,
            default: ''
        },
    })

    function updateCredential() {
        form.patch('/webauthn/credentials/' + props.credentialId + '/name')
        .then(() => {
            notify.success({ text: t('notification.device_successfully_registered') })
            goBack()
        })
    }

    /**
     * Go back to the devices page, giving back the flags the page has been opened with
     */
    function goBack() {
        router.push({ name: 'settings.webauthn.devices', query: route.query })
    }

</script>

<template>
    <StackLayout>
        <template #content>
            <FormWrapper title="heading.rename_device">
                <form @submit.prevent="updateCredential" @keydown="form.onKeydown($event)">
                    <FormField v-model="form.name" fieldName="name" :errorMessage="form.errors.get('name')" inputType="text" label="field.new_name" autofocus />
                    <FormButtons
                        :submitId="'btnEditCredential'"
                        :isBusy="form.isBusy"
                        submitLabel="label.save"
                        :showCancelButton="true"
                        @cancel="goBack"
                    />
                </form>
            </FormWrapper>
        </template>
    </StackLayout>
</template>