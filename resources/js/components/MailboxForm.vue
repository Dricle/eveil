<script setup lang="ts">
import { Form, router, usePage } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import mailboxRoutes from '@/routes/settings/mailboxes'
import type { Mailbox, Project } from '@/types'
import { PROVIDER_PRESETS } from '@/types/mailbox'
import type { ProviderPreset } from '@/types/mailbox'

// Inline rather than a type alias imported through the barrel: an alias there
// silently declares no props at all.
const props = withDefaults(defineProps<{
    open: boolean
    /** The mailbox being edited, or null to connect a new one. */
    mailbox?: Mailbox | null
    projects: Project[]
    /** Ticked when connecting a new mailbox, so a screen that is waiting on this project can say so. */
    defaultProjects?: number[]
    /** The instance has a Google app: Gmail and Workspace can connect without an app password. */
    canConnectGoogle?: boolean
    /** The instance has a Microsoft app: where a company's admin approves it. Null when it has none. */
    microsoftApprovalUrl?: string | null
}>(), {
    mailbox: null,
    defaultProjects: () => [],
    canConnectGoogle: false,
    microsoftApprovalUrl: null
})

const emit = defineEmits<{ 'update:open': [value: boolean], 'saved': [] }>()

const page = usePage()

// Connecting starts on the provider tiles, and the form opens once one is
// picked. 'other' is the form with nothing prefilled.
const provider = ref<ProviderPreset | 'other' | null>(null)
const preset = computed(() => provider.value === 'other' ? null : provider.value)
const picking = computed(() => props.mailbox === null && provider.value === null)
const showServers = ref(false)
const showOptions = ref(false)

// Prefilled from the preset so nobody has to find their provider's host names,
// which is where most of the abandonment happens.
const form = ref(blank())

function blank () {
    return {
        name: '',
        from_name: '',
        from_email: '',
        smtp_host: '',
        smtp_port: 587,
        smtp_username: '',
        smtp_password: '',
        smtp_encryption: 'starttls',
        imap_host: '',
        imap_port: 993,
        imap_username: '',
        imap_password: '',
        imap_encryption: 'tls',
        signature: '',
        daily_limit: 30,
        max_bounce_rate: null as number | null,
        projects: [...props.defaultProjects] as number[]
    }
}

// Rebuilt as the form opens rather than when the mailbox prop changes: closing
// and reopening on the same row has to start from the stored values again,
// passwords blank included.
watch(() => props.open, (isOpen) => {
    if (!isOpen) {
        return
    }

    provider.value = null
    // The two stored passwords change separately, so both have to be in sight.
    showServers.value = props.mailbox !== null
    showOptions.value = props.mailbox !== null
    form.value = props.mailbox === null
        ? blank()
        : {
                ...blank(),
                ...props.mailbox,
                // The columns are nullable, the selects are not: a blank
                // encryption is a plain connection, which these presets never
                // produce and the form has no option for.
                smtp_encryption: props.mailbox.smtp_encryption ?? 'starttls',
                imap_encryption: props.mailbox.imap_encryption ?? 'tls',
                smtp_password: '',
                imap_password: '',
                signature: props.mailbox.signature ?? ''
            }
}, { immediate: true })

function pick (chosen: ProviderPreset | 'other') {
    const { smtp_host, smtp_port, smtp_encryption, imap_host, imap_port, imap_encryption } = chosen === 'other' ? blank() : chosen

    form.value = { ...form.value, smtp_host, smtp_port, smtp_encryption, imap_host, imap_port, imap_encryption }
    provider.value = chosen
    showServers.value = chosen === 'other'
}

// One address and one password are the whole login almost everywhere. The
// fields that usually repeat them follow, until somebody gives them a value
// of their own. Only on a new mailbox: a stored login works, and an edit must
// not change it by way of another field.
type TextField = 'name' | 'from_email' | 'smtp_username' | 'smtp_password' | 'imap_username' | 'imap_password'

function fill (field: TextField, value: string | number, followers: TextField[]) {
    const previous = form.value[field]

    for (const name of props.mailbox ? [field] : [field, ...followers]) {
        if (form.value[name] === previous) {
            form.value[name] = String(value)
        }
    }
}

// An error on a folded field would be a save that does nothing for no reason.
function unfold (errors: Record<string, string>) {
    const failed = Object.keys(errors)

    showServers.value ||= failed.some(name => /^(smtp|imap)_/.test(name) && name !== 'smtp_password')
    showOptions.value ||= failed.some(name => ['name', 'daily_limit', 'max_bounce_rate', 'signature'].includes(name))
}

// A real redirect to Google or Microsoft, so a plain link. From the
// onboarding, the callback brings the run back there.
function connectUrl (account: 'google' | 'microsoft') {
    return mailboxRoutes[account].connect.url(
        { project: page.props.currentProject!.slug },
        page.component === 'Onboarding' ? { query: { onboarding: 1 } } : undefined
    )
}

// Its servers are fixed and it has no password: only the sending details are
// worth showing. The fields stay in the form, hidden, so a save still sends them.
const PROVIDER_NAMES = { google: 'Google', microsoft: 'Microsoft' }
const connectedWith = computed(() => props.mailbox?.connected_with ? PROVIDER_NAMES[props.mailbox.connected_with] : null)

// The providers that can connect with the account itself leave for its consent
// screen. Every other tile opens the form.
const tiles = computed(() => [
    ...PROVIDER_PRESETS.filter(item => !item.selfHostedOnly || page.props.edition === 'self').map(item => ({
        label: item.label,
        hint: { Google: 'Gmail, Workspace', Microsoft: 'Outlook, 365' }[item.label],
        href: item.label === 'Google' && props.canConnectGoogle
            ? connectUrl('google')
            : item.label === 'Microsoft' && props.microsoftApprovalUrl ? connectUrl('microsoft') : undefined,
        choice: item as ProviderPreset | 'other'
    })),
    { label: 'Other', hint: undefined, href: undefined, choice: 'other' as const }
])

const google = PROVIDER_PRESETS.find(item => item.label === 'Google')!

const title = computed(() => {
    if (props.mailbox) {
        return 'Edit mailbox'
    }

    return preset.value ? `Connect ${preset.value.label}` : 'Connect a mailbox'
})

function saved () {
    emit('update:open', false)
    emit('saved')
}
</script>

<template>
    <UModal
        :open="open"
        :title="title"
        :description="picking ? 'Who hosts your email?' : undefined"
        :ui="{ content: 'max-w-2xl' }"
        @update:open="emit('update:open', $event)"
    >
        <template #body>
            <div
                v-if="picking"
                class="space-y-4"
            >
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <component
                        :is="tile.href ? 'a' : 'button'"
                        v-for="tile in tiles"
                        :key="tile.label"
                        :href="tile.href"
                        :type="tile.href ? undefined : 'button'"
                        class="flex h-36 cursor-pointer flex-col items-center justify-center gap-3 rounded-lg p-3 text-center ring ring-default transition-colors hover:bg-elevated/50 hover:ring-primary focus-visible:outline-2 focus-visible:outline-primary"
                        @click="tile.href || pick(tile.choice)"
                    >
                        <svg
                            v-if="tile.label === 'Google'"
                            viewBox="0 0 48 48"
                            class="size-9"
                            aria-hidden="true"
                        >
                            <path
                                fill="#EA4335"
                                d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"
                            />
                            <path
                                fill="#4285F4"
                                d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"
                            />
                            <path
                                fill="#FBBC05"
                                d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"
                            />
                            <path
                                fill="#34A853"
                                d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"
                            />
                        </svg>
                        <svg
                            v-else-if="tile.label === 'Microsoft'"
                            viewBox="0 0 21 21"
                            class="size-9"
                            aria-hidden="true"
                        >
                            <path
                                fill="#F25022"
                                d="M0 0h10v10H0z"
                            />
                            <path
                                fill="#7FBA00"
                                d="M11 0h10v10H11z"
                            />
                            <path
                                fill="#00A4EF"
                                d="M0 11h10v10H0z"
                            />
                            <path
                                fill="#FFB900"
                                d="M11 11h10v10H11z"
                            />
                        </svg>
                        <span
                            v-else
                            class="flex size-9 items-center justify-center rounded-lg bg-elevated text-lg font-semibold text-muted"
                            aria-hidden="true"
                        >
                            <UIcon
                                v-if="tile.choice === 'other'"
                                name="i-lucide-server"
                                class="size-5"
                            />
                            <template v-else>{{ tile.label[0] }}</template>
                        </span>
                        <span class="text-sm font-medium">
                            {{ tile.label }}
                            <span
                                v-if="tile.hint"
                                class="block text-xs font-normal text-muted"
                            >{{ tile.hint }}</span>
                        </span>
                    </component>
                </div>

                <div
                    v-if="canConnectGoogle || microsoftApprovalUrl"
                    class="flex flex-wrap gap-x-4 gap-y-1 text-sm"
                >
                    <UButton
                        v-if="canConnectGoogle"
                        color="neutral"
                        variant="link"
                        class="px-0"
                        label="Use a Google app password"
                        @click="pick(google)"
                    />
                    <UButton
                        v-if="microsoftApprovalUrl"
                        color="neutral"
                        variant="link"
                        class="px-0"
                        trailing-icon="i-lucide-external-link"
                        label="Microsoft admin approval link"
                        title="If Microsoft asks for an admin's approval, send them this link. They approve once, for the whole company."
                        external
                        target="_blank"
                        :href="microsoftApprovalUrl"
                    />
                </div>
            </div>

            <Form
                v-else
                v-slot="{ errors, processing }"
                v-bind="mailbox ? mailboxRoutes.update.form({ project: page.props.currentProject!.slug, mailbox: mailbox.id }) : mailboxRoutes.store.form({ project: page.props.currentProject!.slug })"
                class="space-y-4"
                @success="saved"
                @error="unfold"
            >
                <UAlert
                    v-if="connectedWith"
                    color="neutral"
                    variant="subtle"
                    icon="i-lucide-badge-check"
                    :description="`Connected with your ${connectedWith} account. If it stops working, connect it again.`"
                />

                <div class="grid gap-3 sm:grid-cols-2">
                    <UFormField
                        label="From name"
                        name="from_name"
                        :error="errors.from_name"
                    >
                        <UInput
                            v-model="form.from_name"
                            name="from_name"
                            class="w-full"
                        />
                    </UFormField>

                    <UFormField
                        label="Email address"
                        name="from_email"
                        :error="errors.from_email"
                    >
                        <UInput
                            :model-value="form.from_email"
                            name="from_email"
                            type="email"
                            class="w-full"
                            @update:model-value="fill('from_email', $event, ['name', 'smtp_username', 'imap_username'])"
                        />
                    </UFormField>

                    <UFormField
                        v-show="!connectedWith"
                        class="sm:col-span-2"
                        :label="mailbox ? 'SMTP password' : 'Password'"
                        name="smtp_password"
                        :error="errors.smtp_password"
                    >
                        <UInput
                            :model-value="form.smtp_password"
                            name="smtp_password"
                            type="password"
                            class="w-full"
                            @update:model-value="fill('smtp_password', $event, ['imap_password'])"
                        />
                        <template
                            v-if="mailbox || preset"
                            #help
                        >
                            {{ mailbox ? 'Leave blank to keep the stored one.' : preset?.note }}
                            <ULink
                                v-if="preset?.url"
                                :href="preset.url"
                                external
                                target="_blank"
                                class="text-primary underline"
                            >Create one</ULink>
                        </template>
                    </UFormField>
                </div>

                <UFormField
                    label="Projects allowed to send through it"
                    name="projects"
                >
                    <!-- A group, not a list of checkboxes: a lone UCheckbox
                         is boolean and ignores an array model, so every box
                         read back as unchecked when editing. -->
                    <UCheckboxGroup
                        v-model="form.projects"
                        :items="projects"
                        value-key="id"
                        label-key="name"
                    />
                </UFormField>

                <!-- The checkbox group posts nothing when every box is
                     cleared, and "no project" has to be sendable as a state. -->
                <input
                    v-for="id in form.projects"
                    :key="id"
                    type="hidden"
                    name="projects[]"
                    :value="id"
                >

                <!-- Folded with v-show, never v-if: the form posts the fields
                     it finds in the page, and these have values to send. -->
                <UButton
                    v-if="!connectedWith"
                    color="neutral"
                    variant="link"
                    class="px-0"
                    :icon="showServers ? 'i-lucide-chevron-down' : 'i-lucide-chevron-right'"
                    :aria-expanded="showServers"
                    label="Server settings"
                    @click="showServers = !showServers"
                />

                <div
                    v-show="showServers && !connectedWith"
                    class="grid gap-3 sm:grid-cols-4"
                >
                    <UFormField
                        class="sm:col-span-2"
                        label="SMTP host"
                        name="smtp_host"
                        :error="errors.smtp_host"
                    >
                        <UInput
                            v-model="form.smtp_host"
                            name="smtp_host"
                            class="w-full"
                        />
                    </UFormField>

                    <UFormField
                        label="Port"
                        name="smtp_port"
                        :error="errors.smtp_port"
                    >
                        <UInput
                            v-model="form.smtp_port"
                            name="smtp_port"
                            type="number"
                            class="w-full"
                        />
                    </UFormField>

                    <UFormField
                        label="Encryption"
                        name="smtp_encryption"
                        :error="errors.smtp_encryption"
                    >
                        <USelect
                            v-model="form.smtp_encryption"
                            name="smtp_encryption"
                            :items="[{ label: 'STARTTLS', value: 'starttls' }, { label: 'TLS', value: 'tls' }]"
                            class="w-full"
                        />
                    </UFormField>

                    <UFormField
                        class="sm:col-span-2"
                        label="IMAP host"
                        name="imap_host"
                        :error="errors.imap_host"
                    >
                        <UInput
                            v-model="form.imap_host"
                            name="imap_host"
                            class="w-full"
                        />
                    </UFormField>

                    <UFormField
                        label="Port"
                        name="imap_port"
                        :error="errors.imap_port"
                    >
                        <UInput
                            v-model="form.imap_port"
                            name="imap_port"
                            type="number"
                            class="w-full"
                        />
                    </UFormField>

                    <UFormField
                        label="Encryption"
                        name="imap_encryption"
                        :error="errors.imap_encryption"
                    >
                        <USelect
                            v-model="form.imap_encryption"
                            name="imap_encryption"
                            :items="[{ label: 'TLS', value: 'tls' }, { label: 'STARTTLS', value: 'starttls' }]"
                            class="w-full"
                        />
                    </UFormField>

                    <UFormField
                        class="sm:col-span-2"
                        label="SMTP username"
                        name="smtp_username"
                        :error="errors.smtp_username"
                        help="Usually the full address."
                    >
                        <UInput
                            v-model="form.smtp_username"
                            name="smtp_username"
                            class="w-full"
                        />
                    </UFormField>

                    <UFormField
                        class="sm:col-span-2"
                        label="IMAP username"
                        name="imap_username"
                        :error="errors.imap_username"
                    >
                        <UInput
                            v-model="form.imap_username"
                            name="imap_username"
                            class="w-full"
                        />
                    </UFormField>

                    <UFormField
                        class="sm:col-span-2"
                        label="IMAP password"
                        name="imap_password"
                        :error="errors.imap_password"
                        :help="mailbox ? 'Leave blank to keep the stored one.' : 'Only if it differs from the password above.'"
                    >
                        <UInput
                            v-model="form.imap_password"
                            name="imap_password"
                            type="password"
                            class="w-full"
                        />
                    </UFormField>
                </div>

                <div>
                    <UButton
                        color="neutral"
                        variant="link"
                        class="px-0"
                        :icon="showOptions ? 'i-lucide-chevron-down' : 'i-lucide-chevron-right'"
                        :aria-expanded="showOptions"
                        label="More options"
                        @click="showOptions = !showOptions"
                    />
                </div>

                <div
                    v-show="showOptions"
                    class="space-y-4"
                >
                    <div class="grid gap-3 sm:grid-cols-3">
                        <UFormField
                            label="Name in Eveil"
                            name="name"
                            :error="errors.name"
                        >
                            <UInput
                                v-model="form.name"
                                name="name"
                                class="w-full"
                            />
                        </UFormField>

                        <UFormField
                            label="Daily limit"
                            name="daily_limit"
                            :error="errors.daily_limit"
                            help="Emails a day, across every project."
                        >
                            <UInput
                                v-model="form.daily_limit"
                                name="daily_limit"
                                type="number"
                                class="w-full"
                            />
                        </UFormField>

                        <UFormField
                            label="Pause above this bounce rate"
                            name="max_bounce_rate"
                            :error="errors.max_bounce_rate"
                        >
                            <UInput
                                v-model="form.max_bounce_rate"
                                name="max_bounce_rate"
                                type="number"
                                min="0.01"
                                max="1"
                                step="0.01"
                                placeholder="Default"
                                class="w-full"
                            />
                        </UFormField>
                    </div>

                    <UFormField
                        label="Signature"
                        name="signature"
                        :error="errors.signature"
                        help="Plain text, no links except to your own site."
                    >
                        <UTextarea
                            v-model="form.signature"
                            name="signature"
                            :rows="3"
                            class="w-full"
                        />
                    </UFormField>
                </div>

                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <UButton
                            type="submit"
                            :loading="processing"
                            :label="mailbox ? 'Save' : 'Connect'"
                        />
                        <UButton
                            v-if="!mailbox"
                            color="neutral"
                            variant="ghost"
                            label="Back"
                            @click="provider = null"
                        />
                    </div>

                    <UButton
                        v-if="mailbox"
                        color="error"
                        variant="ghost"
                        label="Remove"
                        @click="router.delete(mailboxRoutes.destroy.url({ project: page.props.currentProject!.slug, mailbox: mailbox.id }), { onSuccess: () => emit('update:open', false) })"
                    />
                </div>
            </Form>
        </template>
    </UModal>
</template>
