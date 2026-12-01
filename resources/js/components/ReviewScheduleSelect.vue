<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import reviewScheduleRoutes from '@/routes/review-schedule'

const props = defineProps<{
    review: 'ads' | 'outreach'
    frequency: string
    // Null on a self-hosted instance, which bills nothing.
    credits: number | null
}>()

const page = usePage()

const LABELS: Record<string, string> = {
    off: 'Never',
    daily: 'Every day',
    weekly: 'Every week',
    biweekly: 'Every 2 weeks',
    monthly: 'Every month'
}

const items = computed(() => (props.review === 'ads'
    ? ['off', 'daily', 'weekly', 'biweekly', 'monthly']
    : ['off', 'weekly', 'biweekly', 'monthly']
).map(value => ({ value, label: LABELS[value] })))

function save (value: string) {
    router.put(
        reviewScheduleRoutes.update.url({ project: page.props.currentProject!.slug }),
        { [`${props.review}_review_frequency`]: value },
        { preserveScroll: true }
    )
}
</script>

<template>
    <div class="flex items-center gap-2 text-sm text-muted">
        <span>Review</span>
        <USelect
            :model-value="frequency"
            :items="items"
            :aria-label="`How often to review ${review}`"
            class="w-36"
            @update:model-value="value => save(String(value))"
        />
        <span v-if="credits !== null">{{ credits }} credits each</span>
    </div>
</template>
