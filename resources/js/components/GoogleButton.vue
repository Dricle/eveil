<script setup lang="ts">
import GoogleLogo from '@/components/GoogleLogo.vue'
import { login } from '@/routes/oauth/google'

defineProps<{
    url?: string | null
}>()
</script>

<template>
    <div class="mb-6 space-y-6">
        <!-- `external`: a real redirect to Google, not an Inertia visit. -->
        <UButton
            :href="login.url(url ? { query: { url } } : undefined)"
            external
            color="neutral"
            variant="outline"
            size="lg"
            block
            label="Continue with Google"
        >
            <template #leading>
                <GoogleLogo class="size-5" />
            </template>
        </UButton>

        <USeparator label="or" />
    </div>
</template>
