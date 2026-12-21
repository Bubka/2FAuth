<script setup>
    import CopyButton from '@/components/CopyButton.vue'
    import AccessLogViewer from '@/components/AccessLogViewer.vue'
    import userService from '@/services/userService'
    import { useNotify } from '@2fauth/ui'
    import { UseColorMode } from '@vueuse/components'
    import { useUserStore } from '@/stores/user'
    import { useBusStore } from '@/stores/bus'
    import { useI18n } from 'vue-i18n'
    import { useErrorHandler } from '@2fauth/stores'
    import { LucideCopy, LucideSquareUser } from '@lucide/vue'
    import { useSettingsBreakpoints } from '@/composables/breakpoints'

    const errorHandler = useErrorHandler()
    const { t } = useI18n()
    const notify = useNotify()
    const router = useRouter()
    const user = useUserStore()
    const bus = useBusStore()
    const $2fauth = inject('2fauth')
    const { isLaptop } = useSettingsBreakpoints()
    const { copy } = useClipboard({ legacy: true })

    const isFetching = ref(false)
    const managedUser = ref(null)
    const listUserPreferences = ref(null)
    const showFullLogLink = ref(false)
    const conversionLink = ref(null)
    const conversionLinkValidity = ref(0)
    const isSendingVerificationLink = ref(false)

    const isEmailVerificationPending = computed(() => managedUser.value && managedUser.value.info.email_verification_satisfied === false)
    const canEditEmail = computed(() => managedUser.value && ! managedUser.value.info.oauth_provider && ! managedUser.value.info.is_admin && ! $2fauth.config.proxyAuth)

    const props = defineProps({
        userId: [Number, String]
    })

    onMounted(async () => {
        await getUser()
    })

    /**
     * Gets the user from backend
     */
    async function getUser() {
        isFetching.value = true

        userService.getById(props.userId, {returnError: true})
        .then(response => {
            managedUser.value = response.data
            bus.username = managedUser.value.info.name
        })
        .catch(error => {
            errorHandler.show(error)
        })
        .finally(() => {
            isFetching.value = false
        })
    }

    /**
     * Resends a pwd reset email to the user
     */
    async function resendPasswordEmail() {
        if (! confirmForYourself()) {
            return false
        }
        
        if (confirm(t('confirmation.purge_password_reset_request')) === true) {
            await userService.resendPasswordEmail(managedUser.value.info.id)
            managedUser.value.password_reset = null
        }
    }

    /**
     * Resets the user password
     */
    async function resetPassword() {
        if (! confirmForYourself()) {
            return false
        }

        if (confirm(t('confirmation.request_password_reset')) === true) {
            userService.resetPassword(managedUser.value.info.id, { returnError: true })
            .then(response => {
                managedUser.value = response.data
                notify.success({ text: t('notification.password_successfully_reset') })
            })
            .catch(error => {
                if(error.response.status === 400) {
                    notify.alert({ text: error.response.data.reason })
                }
                else {
                    errorHandler.show(error)
                }
            })
        }
    }

    /**
     * Sends a verification link to the address of the account
     */
    function sendVerificationLink() {
        isSendingVerificationLink.value = true

        userService.sendVerificationLink(managedUser.value.info.id, { returnError: true })
        .then(() => {
            notify.success({ text: t('notification.verification_link_sent_to_x', { email: managedUser.value.info.email }) })
        })
        .catch(error => {
            if (error.response.status === 400) {
                // The state of the account changed in the meantime (e.g. verified by the user)
                notify.alert({ text: error.response.data.reason })
                getUser()
            }
            else if (error.response.status === 424 || error.response.status === 429) {
                notify.alert({ text: error.response.data.message })
            }
            else {
                errorHandler.show(error)
            }
        })
        .finally(() => {
            isSendingVerificationLink.value = false
        })
    }

    /**
     * Generates a link letting an SSO user turn its account into a local one
     */
    async function createConversionLink() {
        if (! confirmForYourself()) {
            return false
        }

        if (confirm(t('confirmation.get_conversion_link')) === true) {
            userService.createSsoConversionLink(managedUser.value.info.id, { returnError: true })
            .then(response => {
                conversionLink.value = response.data.link
                conversionLinkValidity.value = Math.round(response.data.expires_in / 60)
            })
            .catch(error => {
                if(error.response.status === 400) {
                    notify.alert({ text: error.response.data.reason })
                }
                else {
                    errorHandler.show(error)
                }
            })
        }
    }

    /**
     * Copies data to clipboard and notifies on success
     */
    function copyToClipboard(data) {
        copy(data)
        notify.success({ text: t('notification.copied_to_clipboard') })
    }

    /**
     * Set admin role
     * 
     * @param {string} preference 
     * @param {boolean} isAdmin 
     */
    function saveAdminRole(isAdmin) {
        if (! confirm(t('confirmation.change_admin_role'))) {
            nextTick().then(() => {
                    managedUser.value.info.is_admin = ! isAdmin
                })
            return
        }

        if(isAdmin === false && managedUser.value.info.id === user.id) {
            if (! confirm(t('confirmation.demote_own_account'))) {
                nextTick().then(() => {
                    managedUser.value.info.is_admin = true
                })
                return
            }
        }

        userService.promote(managedUser.value.info.id, { 'is_admin': isAdmin }, { returnError: true }).then(response => {
            managedUser.value.info.is_admin = response.data.info.is_admin
            notify.success({ text: t('notification.user_role_updated') })
        })
        .catch(error => {
            managedUser.value.info.is_admin = ! isAdmin

            if( error.response.status === 403 ) {
                notify.alert({ text: error.response.data.message })
            }
            else {
                errorHandler.show(error)
            }
        })
    }

    /**
     * submit user account deletion
     */
    function deleteUser() {
        if (! confirmForYourself()) {
            return false
        }

        if(confirm(t('confirmation.delete_user'))) {
            userService.delete(managedUser.value.info.id, { returnError: true }).then(response => {
                notify.success({ text: t('notification.user_account_successfully_deleted') })
                router.push({ name: 'admin.users' });
            })
            .catch(error => {
                if( error.response.status === 403 ) {
                    notify.alert({ text: error.response.data.message })
                }
                else {
                    errorHandler.show(error)
                }
            })
        }
    }

    /**
     * submit user account deletion
     */
    function revokePATs() {
        if (! confirmForYourself()) {
            return false
        }

        userService.revokePATs(managedUser.value.info.id).then(response => {
            managedUser.value.valid_personal_access_tokens = 0
            notify.success({ text: t('notification.pats_succesfully_revoked') })
        })
    }

    /**
     * submit user account deletion
     */
    function revokeWebauthnCredentials() {
        if (! confirmForYourself()) {
            return false
        }

        userService.revokeWebauthnCredentials(managedUser.value.info.id).then(response => {
            managedUser.value.valid_personal_access_tokens = 0
            notify.success({ text: t('notification.security_devices_succesfully_revoked') })
        })
    }

    /**
     * Confirmation for modification on own account
     */
    function confirmForYourself() {
        if(managedUser.value.info.id === user.id) {
            if (! confirm(t('confirmation.edit_own_account'))) {
                return false
            }
        }
        return true
    }

    const userRef = useTemplateRef('heading-user')
    const accessRef = useTemplateRef('heading-access')
    const lastAccessesRef = useTemplateRef('heading-lastAccesses')
    const preferencesRef = useTemplateRef('heading-preferences')
    const dangerZoneRef = useTemplateRef('heading-dangerZone')

    const scrollTo = (elRef) => {
        if (!elRef) return

        elRef.scrollIntoView({ behavior: 'smooth' })
    }
    
</script>


<template>
    <UseColorMode v-slot="{ mode }">
    <StackLayout>
        <template #content>
            <ResponsiveWidthWrapper>
                <h1 ref="heading-user" class="title mb-6">
                    {{ $t('heading.user_management') }}
                </h1>
                <div v-if="isLaptop && user.preferences.showQuickNavMenus" class="pr-5 settings-menu">
                    <aside class="menu">
                        <ul class="menu-list">
                            <li><button @click="scrollTo(userRef)">{{ $t('heading.user') }}</button></li>
                            <li v-if="!$2fauth.config.proxyAuth">
                                <button @click="scrollTo(accessRef)" class="has-ellipsis">{{ $t('heading.access') }}</button>
                                <ul class="mt-1">
                                    <li><button @click="scrollTo(lastAccessesRef)">{{ $t('heading.last_accesses') }}</button></li>
                                </ul>
                            </li>
                            <li><button @click="scrollTo(dangerZoneRef)">{{ $t('heading.danger_zone') }}</button></li>
                            <li><button @click="scrollTo(preferencesRef)">{{ $t('heading.preferences') }}</button></li>
                        </ul>
                    </aside>
                </div>
                <!-- user info -->
                <div v-if="! isFetching && managedUser">
                    <div class="columns is-mobile is-2">
                        <div class="column is-narrow" :class="mode == 'dark' ? 'has-text-grey' : 'has-text-grey-dark'">
                            <LucideSquareUser :strokeWidth="1" class="icon-size-3" />
                        </div>
                        <div class="column">
                            <p class="title is-4" :class="mode == 'dark' ? 'has-text-grey-lighter' : 'has-text-grey-dark'">
                                {{ managedUser.info.name }}
                            </p>
                            <p class="subtitle is-6 mb-1">
                                {{ managedUser.info.email }}
                                <router-link v-if="canEditEmail" id="lnkEditEmail" class="button tag ml-2" :class="mode == 'dark' ? 'is-dark has-background-link' : 'is-white'" :to="{ name: 'admin.editUser', params: { userId: managedUser.info.id } }">
                                    {{ $t('label.edit') }}
                                </router-link>
                            </p>
                        </div>
                    </div>
                    <!-- user info -->
                    <p class="is-size-6 is-size-7-mobile has-text-grey">
                        #{{ managedUser.info.id }} - {{ $t('message.registered_on_date', { date: managedUser.info.created_at }) }} - {{ $t('message.last_seen_on_date', { date: managedUser.info.last_seen_at }) }}
                    </p>
                    <!-- 2FA count -->
                    <p class="block has-text-grey-light">
                        {{ $t('message.twofa_accounts_count', { count: managedUser.info.twofaccounts_count }) }}
                    </p>
                    <!-- pending email banner -->
                    <div v-if="managedUser.info.pending_email" class="notification is-warning is-size-7-mobile has-text-centered">
                        {{ $t('message.email_change_pending_for_x', { email: managedUser.info.pending_email }) }}
                    </div>
                    <!-- unverified email banner -->
                    <div v-if="isEmailVerificationPending" class="notification is-warning is-size-7-mobile has-text-centered">
                        <span class="is-block mb-2">{{ $t('message.email_not_verified_by_admin_help') }}</span>
                        <VueButton id="btnSendVerificationLink" nativeType="button" :isLoading="isSendingVerificationLink" class="is-small" :color="'is-dark'" @click="sendVerificationLink">
                            {{ $t('label.resend_verification_link') }}
                        </VueButton>
                    </div>
                    <!-- oauth banner -->
                    <div v-if="managedUser.info.oauth_provider" class="notification is-dark is-size-7-mobile has-text-centered has-text-warning">
                        {{ $t('message.account_bound_to_x_via_oauth', { provider: managedUser.info.oauth_provider }) }}
                    </div>
                    <!-- external account ID -->
                     <div v-if="managedUser.info.oauth_provider" class="block">
                        <div class="has-text-grey is-flex is-justify-content-space-between is-align-items-center">
                            <div>
                                <span class="has-text-weight-bold">{{ $t('field.oauth_id') }}</span>
                                <span class="is-block is-family-monospace has-text-grey-dark">{{ managedUser.info.oauth_id }}</span>
                            </div>
                            <div v-if="!managedUser.info.is_admin" class="ml-3 is-pulled-right">
                                <router-link id="lnkEditSsoId" class="button tag" :class="mode == 'dark' ? 'is-dark has-background-link' : 'is-white'" :to="{ name: 'admin.editUser', params: { userId: managedUser.info.id } }">
                                    {{ $t('label.edit') }}
                                </router-link>
                            </div>
                        </div>
                        <div class="help">
                            <span class="help">{{ $t('message.oauth_id_edit_help') }}</span>
                        </div>
                    </div>
                    <h2 v-if="!$2fauth.config.proxyAuth" ref="heading-access" class="title is-4">{{ $t('heading.access') }}</h2>
                    <!-- access -->
                    <div v-if="!$2fauth.config.proxyAuth" class="block">
                        <!-- SSO account: no local password, conversion link or console recovery -->
                        <div v-if="managedUser.info.oauth_provider" class="list-item pt-0 is-size-6 is-size-6-mobile has-text-grey">
                            <div class="mb-3 is-flex is-justify-content-space-between">
                                <div>
                                    <span class="has-text-weight-bold">{{ $t('heading.password') }}</span>
                                </div>
                                <div v-if="!managedUser.info.is_admin">
                                    <div class="tags ml-3 is-right">
                                        <button type="button" class="button tag is-pulled-right" :class="mode == 'dark' ? 'is-dark has-background-link' : 'is-white'" @click="createConversionLink" :title="$t('tooltip.get_conversion_link')">
                                            {{ $t('label.get_conversion_link') }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="is-size-7 is-size-7-mobile">
                                <span v-if="managedUser.info.is_admin" class="notification is-warning is-block">
                                    {{ $t('message.sso_admin_recovery_help') }} (<a id="lnkSsoDocs" class="is-link" tabindex="0" :href="$2fauth.urls.ssoConversionDocUrl" target="_blank">
                                        {{ $t('link.sso_documentation') }}
                                    </a>)
                                </span>
                                <template v-else>
                                    <span class="is-block block has-text-grey-dark">{{ $t('message.sso_conversion_help') }}</span>
                                    <span class="is-block block is-left-bordered-danger">{{ $t('message.sso_conversion_link_warning') }}</span>
                                </template>
                                <div v-if="!managedUser.info.is_admin && conversionLink" class="notification is-warning">
                                    <span class="is-block mb-2">{{ $t('message.sso_conversion_link_help', { hours: conversionLinkValidity }) }}</span>
                                    <div class="row">
                                        <div class="field">
                                            <div class="control is-expanded has-icons-right">
                                                <input class="input is-small" type="text" readonly :value="conversionLink" @focus="$event.target.select()" />
                                                <span class="icon is-small is-right is-clickable" :class="mode == 'dark' ? 'has-text-grey-light' : 'has-text-grey-dark'" @click.stop="copyToClipboard(conversionLink)">
                                                    <LucideCopy :strokeWidth="1"/>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <!-- reset password -->
                        <div v-else class="list-item pt-0 is-size-6 is-size-6-mobile has-text-grey">
                            <div class="mb-3 is-flex is-justify-content-space-between">
                                <div>
                                    <span class="has-text-weight-bold">{{ $t('heading.password') }}</span>
                                </div>
                                <div>
                                    <div class="tags ml-3 is-right">
                                        <!-- resend email button -->
                                        <button type="button" v-if="managedUser.password_reset" class="button tag is-pulled-right" :class="mode == 'dark' ? 'is-dark has-background-link' : 'is-white'" @click="resendPasswordEmail" :title="$t('tooltip.resend_email_title')">
                                            {{ $t('label.resend_email') }}
                                        </button>
                                        <!-- reset password button -->
                                        <button type="button" class="button tag is-pulled-right " :class="mode == 'dark' ? 'is-dark has-background-link' : 'is-white'" @click="resetPassword" :title="$t('tooltip.reset_password_title')">
                                            {{ $t('label.reset_password') }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="is-size-7 is-size-7-mobile has-text-grey-dark">
                                <span v-if="managedUser.password_reset === 0" class="is-block block">{{ $t('message.password_request_expired') }}</span>
                                <span v-else-if="managedUser.password_reset" class="is-block block">{{ $t('message.password_requested_on_t', { datetime: managedUser.password_reset }) }}</span>
                                <span v-if="managedUser.password_reset" class="is-block block">{{ $t('message.resend_email_help') }}</span>
                                <span class="is-block block">{{ $t('message.reset_password_help') }}</span>
                            </div>
                        </div>
                        <!-- personal access tokens -->
                        <div class="list-item is-size-6 is-size-6-mobile has-text-grey is-flex is-justify-content-space-between">
                            <div>
                                <span class="has-text-weight-bold">{{ $t('heading.personal_access_tokens') }}</span>
                                <span class="is-block is-family-primary has-text-grey-dark">
                                    {{ $t('message.user_has_x_active_pat', { count: managedUser.valid_personal_access_tokens }) }}
                                </span>
                            </div>
                            <div v-if="managedUser.valid_personal_access_tokens > 0">
                                <div class="tags ml-3 is-right">
                                    <!-- manage link -->
                                    <button type="button" class="button tag is-pulled-right" :class="mode == 'dark' ? 'is-dark has-background-link' : 'is-white'" @click="revokePATs" :title="$t('tooltip.revoke_all_pat_for_user')">
                                        {{ $t('label.revoke') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                        <!-- webauthn devices -->
                        <div class="list-item is-size-6 is-size-6-mobile has-text-grey is-flex is-justify-content-space-between">
                            <div>
                                <span class="has-text-weight-bold">{{ $t('heading.security_devices') }}</span>
                                <span class="is-block has-text-grey-dark">
                                    {{ $t('message.user_has_x_security_devices', { count: managedUser.webauthn_credentials }) }}
                                </span>
                            </div>
                            <div v-if="managedUser.webauthn_credentials > 0">
                                <div class="tags ml-3 is-right">
                                    <!-- manage link -->
                                    <button type="button" class="button tag is-pulled-right" :class="mode == 'dark' ? 'is-dark has-background-link' : 'is-white'" :title="$t('tooltip.revoke_all_devices_for_user')">
                                        {{ $t('label.revoke') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- last access -->
                    <div class="block">
                        <h3 ref="heading-lastAccesses" class="title is-5 mb-2">{{ $t('heading.last_accesses') }}</h3>
                        <AccessLogViewer v-if="managedUser" :userId="props.userId" :lastOnly="true" @has-more-entries="showFullLogLink = true"/>
                    </div>
                    <div v-if="showFullLogLink" class="block is-size-6 is-size-7-mobile has-text-grey">
                        {{ $t('message.log_has_more_entries') }} <router-link id="lnkFullLogs" class="is-link" :to="{ name: 'admin.logs.access', params: { userId: props.userId }}" >
                            {{ $t('link.see_full_log') }}.
                        </router-link>
                    </div>
                    <!-- danger zone -->
                    <h2 ref="heading-dangerZone" class="title is-4 has-text-danger">{{ $t('heading.danger_zone') }}</h2>
                    <!-- isAdmin option -->
                    <div class="block">
                        <FormCheckbox v-model="managedUser.info.is_admin" @update:model-value="val => saveAdminRole(val === true)" :isDanger="true" fieldName="is_admin" label="field.is_admin" help="field.is_admin.help" />
                    </div>
                    <div class="block is-left-bordered-danger">
                        <div class="block is-size-6 is-size-7-mobile">
                            {{  $t('message.delete_this_user_legend') }}
                            <span class="is-block has-text-grey has-text-weight-bold">
                                {{  $t('message.this_is_not_soft_delete') }}
                            </span>
                        </div>
                        <button type="button" class="button is-danger" @click="deleteUser" title="delete">
                            {{  $t('label.delete_this_user') }}
                        </button>
                    </div>
                    <!-- preferences -->
                    <h2 ref="heading-preferences" class="title is-4">{{ $t('heading.preferences') }}</h2>
                    <div class="about-debug box is-family-monospace is-size-7 is-shadowless">
                        <CopyButton id="btnCopyEnvVars" :token="listUserPreferences?.innerText" />
                        <ul ref="listUserPreferences" id="listUserPreferences">
                            <li v-for="(value, preference) in managedUser.info.preferences" :value="value" :key="preference">
                                <b>{{preference}}</b>: <span class="has-text-grey">{{value}}</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </ResponsiveWidthWrapper>
            <!-- loader -->
            <Spinner v-if="isFetching || ! managedUser" :isVisible="true" type="fullscreen-overlay" message="message.fetching_data" />
        </template>
        <template #footer>
            <VueFooter>
                <template #default>
                    <NavigationButton action="back" @goback="router.push({ name: 'admin.users' })" :previous-page-title="$t('title.admin.users')" />
                    <NavigationButton action="close" @closed="router.push({ name: 'accounts' })" :current-page-title="$t('title.admin.manageUser')" />
                </template>
            </VueFooter>
        </template>
    </StackLayout>
    </UseColorMode>
</template>
