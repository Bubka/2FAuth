<script setup>
    import Form from '@/components/formElements/Form'
    import { useNotify } from '@2fauth/ui'
    import { useUserStore } from '@/stores/user'
    import { useErrorHandler } from '@2fauth/stores'
    import { useI18n } from 'vue-i18n'
    import { UseColorMode } from '@vueuse/components'

    const { t } = useI18n()
    const notify = useNotify()
    const form = reactive(new Form())
    const user = useUserStore()
    const errorHandler = useErrorHandler()

    /**
     * Submits the new link request to the backend
     */
    function ResendVerificationLink() {
        notify.clear()

        form.post('/user/email/verification-notification').then(response => {
            notify.success({ text: t('notification.new_verification_link_sent') })
        })
    }

    /**
     * Continues to the accounts page
     */
    function ContinueToAccounts() {
        user.refreshProfile()
        .then(() => {
            if (user.emailVerificationSatisfied) {
                router.push({ name: 'accounts' })
            }
            else {
                notify.error({ text: t('notification.email_not_verified') })
            }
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
            <ResponsiveWidthWrapper>
            <UseColorMode v-slot="{ mode }">
                <h1 class="title">{{ $t('title.verify_your_email') }}</h1>
                <p class="block">
                    <i18n-t keypath="message.verification_link_has_been_sent_to_x" tag="span">
                        <template v-slot:email>
                            <span :class="mode === 'dark' ? 'has-text-grey' : 'has-text-black'">{{ user.email }}</span>
                        </template>
                    </i18n-t>
                </p>
                <p class="block">{{ $t('message.verification_link_check_your_inbox') }}</p>
                <p>{{ $t('message.verification_link_request_new_one') }}</p>
                <form @submit.prevent="ResendVerificationLink" @keydown="form.onKeydown($event)">
                    <div class="field is-grouped">
                        <div class="control">
                            <!-- resent button -->
                            <VueButton nativeType="submit" :id="'btnResendLink'" :isLoading="form.isBusy" :title="$t('tooltip.resend_email_with_verification_link')">
                                {{ $t('label.resend_verification_email') }}
                            </VueButton>
                        </div>
                    </div>
                </form>
                <div class="nav-links">
                    <p>
                        {{ $t('message.already_verified') }}&nbsp;
                        <RouterLink id="lnkLogin" :to="{ name: 'accounts' }" @click.prevent="ContinueToAccounts" class="is-link">
                            {{ $t('link.continue') }}
                        </RouterLink>
                    </p>
                    <p>
                        {{ $t('message.page_you_can_view_for_now') }}&nbsp;
                        <RouterLink id="lnkSettings" :to="{ name: 'settings.options' }" class="is-link">
                            {{ $t('link.settings') }}
                        </RouterLink>
                    </p>
                </div>
            </UseColorMode>
            </ResponsiveWidthWrapper>
        </template>
        <template #footer>
            <VueFooter />
        </template>
    </StackLayout>
</template>
