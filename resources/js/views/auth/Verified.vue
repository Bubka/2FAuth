<script setup>
    import Form from '@/components/formElements/Form'
    import { useNotify } from '@2fauth/ui'
    import { useUserStore } from '@/stores/user'
    import { LucideCheck } from '@lucide/vue'
    import { UseColorMode } from '@vueuse/components'

    const notify = useNotify()
    const form = reactive(new Form())
    const user = useUserStore()

    /**
     * Submits the new link request to the backend
     */
    function ResendVerificationLink() {
        notify.clear()

        form.post('/user/email/verification-notification').then(response => {
            notify.success({ text: t('notification.new_verification_link_sent') })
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
                <h1 class="title">{{ $t('title.verified') }}
                    <span class="mr-3 has-text-success icon is-medium has-radius-rounded" :class="mode == 'dark' ? 'has-background-grey-darker' : 'has-background-grey-lighter'">
                        <LucideCheck  />
                    </span></h1>
                <p class="block">
                    <span class="is-block">
                        {{ $t('message.your_email_has_been_verified') }}
                    </span>
                </p>
                <RouterLink id="lnkContinue" :to="{ name: 'login' }" class="button is-link">
                    {{ $t('link.sign_in') }}
                </RouterLink>
            </UseColorMode>
            </ResponsiveWidthWrapper>
        </template>
        <template #footer>
            <VueFooter />
        </template>
    </StackLayout>
</template>
