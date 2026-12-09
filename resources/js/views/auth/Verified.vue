<script setup>
    import { LucideCheck } from '@lucide/vue'
    import { UseColorMode } from '@vueuse/components'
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
