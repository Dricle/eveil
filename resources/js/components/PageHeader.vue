<script setup lang="ts">
// The one page header: title, one line of explanation, actions in the same
// place on every screen. On a phone the actions drop under the title.
defineProps<{
    title: string
    description?: string
}>()
</script>

<template>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0 flex-1 basis-72 space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-lg font-semibold text-balance text-highlighted">
                    {{ title }}
                </h2>
                <slot name="badge" />
            </div>
            <p
                v-if="description"
                class="max-w-[70ch] text-sm text-pretty text-muted"
            >
                {{ description }}
            </p>
        </div>

        <div
            v-if="$slots.actions"
            class="flex max-w-full min-w-0 flex-wrap items-end gap-2"
        >
            <slot name="actions" />
        </div>
    </div>
</template>
