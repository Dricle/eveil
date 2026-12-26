<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3'
import { ref } from 'vue'
import launchRoutes from '@/routes/launch'

defineProps<{
    kit: {
        fields: { name: string, text: string, max_characters: number }[] | null
        writing: boolean
        error: string | null
    }
}>()

const page = usePage()
const toast = useToast()
const busy = ref(false)

function write () {
    busy.value = true
    router.post(launchRoutes.kit.store.url({ project: page.props.currentProject!.slug }), {}, {
        preserveScroll: true,
        onSuccess: () => toast.add({ title: 'Writing your listing. It appears here in a moment.', color: 'success' }),
        onFinish: () => busy.value = false
    })
}

async function copy (text: string) {
    try {
        await navigator.clipboard.writeText(text)
        toast.add({ title: 'Copied', color: 'success' })
    } catch {
        toast.add({ title: 'Could not copy, select and copy manually', color: 'error' })
    }
}
</script>

<template>
    <section class="space-y-3 rounded-lg border border-default p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="min-w-0">
                <h3 class="font-medium">
                    Your listing
                </h3>
                <p class="text-sm text-muted">
                    What to paste into most forms, in every usual length.
                </p>
            </div>
            <UButton
                :label="kit.fields ? 'Rewrite listing' : 'Write listing'"
                icon="i-lucide-sparkles"
                color="neutral"
                variant="subtle"
                size="sm"
                :loading="busy || kit.writing"
                @click="write"
            />
        </div>

        <UAlert
            v-if="kit.error"
            color="error"
            variant="subtle"
            title="The listing could not be written"
            :description="kit.error"
        />

        <dl
            v-if="kit.fields"
            class="divide-y divide-default"
        >
            <div
                v-for="field in kit.fields"
                :key="field.name"
                class="flex items-start gap-3 py-3"
            >
                <div class="min-w-0 flex-1">
                    <dt class="text-xs text-muted">
                        {{ field.name }}
                        <span :class="field.max_characters && [...field.text].length > field.max_characters ? 'text-error' : ''">
                            ({{ [...field.text].length }}<template v-if="field.max_characters">/{{ field.max_characters }}</template>)
                        </span>
                    </dt>
                    <dd class="mt-1 whitespace-pre-line text-sm">
                        {{ field.text }}
                    </dd>
                </div>
                <UButton
                    icon="i-lucide-copy"
                    color="neutral"
                    variant="ghost"
                    size="sm"
                    :aria-label="`Copy ${field.name}`"
                    @click="copy(field.text)"
                />
            </div>
        </dl>
    </section>
</template>
