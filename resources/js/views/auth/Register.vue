<script setup>
    import Form from '@/components/formElements/Form'
    import { useUserStore } from '@/stores/user'
    import { useAppSettingsStore } from '@/stores/appSettings'

    const user = useUserStore()
    const appSettings = useAppSettingsStore()
    
    const registerForm = reactive(new Form({
        name : '',
        email : '',
        password : '',
        password_confirmation : '',
    }))

    /**
     * Register a new user
     */
    async function register(e) {
        registerForm.password_confirmation = registerForm.password

        registerForm.post('/user').then(response => {
            user.$patch({
                id: response.data.id,
                name: response.data.name,
                email: response.data.email,
                preferences: response.data.preferences,
                isAdmin: response.data.is_admin ?? false,
                emailVerificationSatisfied: response.data.email_verification_satisfied,
                pendingEmail: response.data.pending_email,
            })
            user.applyTheme()

            for (const [key, value] of Object.entries(response?.data?.appSettings || {})) {
                appSettings[key] = value
            }

            router.push({ name: 'accounts' })
        })
    }
</script>

<template>
    <StackLayout>
        <template #content>
            <FormWrapper title="heading.register" punchline="message.welcome_to_2fauth">
                <div class="block">
                    {{ $t('message.you_need_an_account_to_go_further') }}
                </div>
                <form @submit.prevent="register" @keydown="registerForm.onKeydown($event)">
                    <FormField v-model="registerForm.name" fieldName="name" :errorMessage="registerForm.errors.get('name')" inputType="text" label="field.name" autocomplete="username" :maxLength="255" autofocus />
                    <FormField v-model="registerForm.email" fieldName="email" :errorMessage="registerForm.errors.get('email')" inputType="email" label="field.email" autocomplete="email" :maxLength="255" />
                    <FormPasswordField v-model="registerForm.password" fieldName="password" :errorMessage="registerForm.errors.get('password')" :showRules="true" :enforceRules="appSettings.enforceStrongPasswords" autocomplete="new-password" label="field.password" />
                    <FormButtons :isBusy="registerForm.isBusy" :isDisabled="registerForm.isDisabled" submitLabel="label.register" submitId="btnRegister" />
                </form>
                <div class="nav-links">
                    <p>{{ $t('message.already_registered') }}&nbsp;<RouterLink id="lnkSignIn" :to="{ name: 'login' }" class="is-link">{{ $t('link.sign_in') }}</RouterLink></p>
                </div>
            </FormWrapper>
        </template>
        <template #footer>
            <VueFooter />
        </template>
    </StackLayout>
</template>
