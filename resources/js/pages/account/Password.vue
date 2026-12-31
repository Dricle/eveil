<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3'
import AccountLayout from '@/layouts/AccountLayout.vue'
import AppLayout from '@/layouts/AppLayout.vue'
import { update } from '@/routes/user-password'

defineOptions({ layout: [AppLayout, [AccountLayout, { title: 'Password' }]] })
</script>

<template>
    <Head title="Password" />

    <UCard>
        <template #header>
            <h2 class="font-medium">
                Password
            </h2>
            <p class="mt-1 text-sm text-neutral-500">
                Changing it does not sign your other sessions out. Signed up
                with Google? Log out and use "Forgot it?" on the login screen
                to set a password.
            </p>
        </template>

        <Form
            v-slot="{ errors, processing, recentlySuccessful }"
            v-bind="update.form()"
            error-bag="updatePassword"
            reset-on-success
            class="space-y-4"
        >
            <UFormField
                label="Current password"
                name="current_password"
                :error="errors.current_password"
            >
                <UInput
                    name="current_password"
                    type="password"
                    autocomplete="current-password"
                    required
                    class="w-full"
                />
            </UFormField>

            <UFormField
                label="New password"
                name="password"
                :error="errors.password"
            >
                <UInput
                    name="password"
                    type="password"
                    autocomplete="new-password"
                    required
                    class="w-full"
                />
            </UFormField>

            <UFormField
                label="Confirm new password"
                name="password_confirmation"
            >
                <UInput
                    name="password_confirmation"
                    type="password"
                    autocomplete="new-password"
                    required
                    class="w-full"
                />
            </UFormField>

            <div class="flex items-center gap-3">
                <UButton
                    type="submit"
                    :loading="processing"
                    label="Change password"
                />
                <span
                    v-if="recentlySuccessful"
                    class="text-sm text-neutral-500"
                >Changed.</span>
            </div>
        </Form>
    </UCard>
</template>
