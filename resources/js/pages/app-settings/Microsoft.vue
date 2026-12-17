<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import AppSettingsLayout from '@/layouts/AppSettingsLayout.vue'
import microsoftRoutes from '@/routes/app-settings/microsoft'

defineOptions({ layout: [AppLayout, [AppSettingsLayout, { title: 'Microsoft' }]] })

defineProps<{
    clientId: string | null
    redirectUri: string
}>()
</script>

<template>
    <Head title="Microsoft" />

    <div class="space-y-4">
        <UCard>
            <template #header>
                <h2 class="font-medium">
                    Microsoft app
                </h2>
                <p class="mt-1 text-sm text-muted">
                    This instance's own Microsoft app, behind "Connect with
                    Microsoft" on the mailbox form: Microsoft 365 and Outlook
                    mailboxes then connect without a password. An app
                    registration from the Azure portal, open to any
                    organization and personal accounts, with the Mail.ReadWrite
                    and Mail.Send permissions. The secret is encrypted and never
                    sent back to this page.
                </p>
            </template>

            <div class="space-y-3">
                <div class="flex flex-wrap items-center gap-3 rounded-lg p-3 ring ring-default">
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium">
                            {{ clientId ?? 'Not configured' }}
                        </p>
                    </div>

                    <UBadge
                        :color="clientId ? 'success' : 'neutral'"
                        variant="subtle"
                        :label="clientId ? 'Configured' : 'No app configured'"
                    />

                    <UButton
                        v-if="clientId"
                        color="error"
                        variant="ghost"
                        size="xs"
                        icon="i-lucide-trash-2"
                        aria-label="Remove the stored credentials"
                        @click="router.delete(microsoftRoutes.destroy.url(), { preserveScroll: true })"
                    />
                </div>

                <UFormField
                    label="Redirect URI"
                    help="Add it to the app registration as a Web redirect URI."
                >
                    <UInput
                        :model-value="redirectUri"
                        readonly
                        class="w-full"
                    />
                </UFormField>
            </div>
        </UCard>

        <UCard>
            <template #header>
                <h2 class="font-medium">
                    Save the app credentials
                </h2>
            </template>

            <Form
                v-slot="{ errors, processing }"
                v-bind="microsoftRoutes.update.form()"
                reset-on-success
                class="space-y-4"
            >
                <UFormField
                    label="Application (client) ID"
                    name="client_id"
                    :error="errors.client_id"
                >
                    <UInput
                        name="client_id"
                        required
                        class="w-full max-w-md"
                    />
                </UFormField>

                <UFormField
                    label="Client secret"
                    help="The secret's Value, not its ID. Microsoft makes it expire: save a new one here before that date, or every Microsoft mailbox stops."
                    name="client_secret"
                    :error="errors.client_secret"
                >
                    <UInput
                        name="client_secret"
                        type="password"
                        required
                        class="w-full max-w-md"
                    />
                </UFormField>

                <UButton
                    type="submit"
                    :loading="processing"
                    label="Save"
                />
            </Form>
        </UCard>
    </div>
</template>
