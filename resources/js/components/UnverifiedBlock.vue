<template>
    <i18n-t keypath="message.unverified_accound" tag="div" class="notification is-warning has-text-centered">
        <template v-slot:link>
            <RouterLink class="is-link is-block" :to="{ name: 'verify' }">
                {{ $t('link.get_new_link') }}
            </RouterLink>
        </template>
    </i18n-t>
</template>