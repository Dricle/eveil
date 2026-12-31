<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import AppSettingsLayout from '@/layouts/AppSettingsLayout.vue'
import googleRoutes from '@/routes/app-settings/google'

defineOptions({ layout: [AppLayout, [AppSettingsLayout, { title: 'Google' }]] })

defineProps<{
    clientId: string | null
    redirectUri: string
}>()
</script>

<template>
    <Head title="Google" />

    <div class="space-y-4">
        <UCard>
            <template #header>
                <h2 class="font-medium">
                    Google app
                </h2>
                <p class="mt-1 text-sm text-muted">
                    This instance's own Google OAuth client, behind "Connect
                    with Google" on the mailbox form: Gmail and Workspace
                    mailboxes then connect without an app password. It also adds
                    "Continue with Google" to the login and sign-up screens. A Web
                    application client from the Google Cloud console, with the
                    https://mail.google.com/ scope on its consent screen. The
                    secret is encrypted and never sent back to this page.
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
                        @click="router.delete(googleRoutes.destroy.url(), { preserveScroll: true })"
                    />
                </div>

                <UFormField
                    label="Authorized redirect URI"
                    help="Add it to the client's authorized redirect URIs on the Google Cloud console."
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
                v-bind="googleRoutes.update.form()"
                reset-on-success
                class="space-y-4"
            >
                <UFormField
                    label="Client ID"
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
