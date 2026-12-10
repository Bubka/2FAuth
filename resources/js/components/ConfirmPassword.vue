<script setup>
    import { useNotify } from '@2fauth/ui'
    import { useI18n } from 'vue-i18n'
    const { t } = useI18n()
    import { useErrorHandler } from '@2fauth/stores'
    
    const errorHandler = useErrorHandler()
    const notify = useNotify()

    const form = reactive(new Form({
        password: ''
    }))
    
    const isActive = defineModel('isActive')

    const emit = defineEmits(['confirmed'])
    
    watch(isActive, (val) => {
        if (val == false) {
            form.errors.clear()
        }
    })

    const showFooterMenu = ref(false)

    /**
     * Confirm the password using the backend
     */
    function confirmPassword() {
        notify.clear()

        form.post('/confirm-password', {returnError: true}).then(async (response) => {
            form.password = ''
            emit('confirmed')
        })
        .catch(error => {
            if( error.response?.status === 401 ) {
                notify.alert({text: t('notification.authentication_failed'), duration: 10000 })
            }
            else if( error.response?.status !== 422 ) {
                errorHandler.show(error)
            }
        })
    }

</script>

<template>
    
    <!-- otp modal -->
    <Modal v-model:is-active="isActive" v-model:show-footer-menu="showFooterMenu">
        <div class="columns is-centered">
            <div class="column is-two-thirds-desktop">
                <form id="frmConfirmPassword" @submit.prevent="confirmPassword" @keydown="form.onKeydown($event)">
                    <FormPasswordField v-model="form.password" fieldName="password" :errorMessage="form.errors.get('password')" label="field.reenter_password" autocomplete="current-password" autofocus />
                    <FormButtons :isBusy="form.isBusy" submitLabel="label.submit" submitId="btnSubmit"/>
                </form>
            </div>
        </div>
    </Modal>
</template>