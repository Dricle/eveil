<script setup lang="ts">
import { usePage } from '@inertiajs/vue3'
import { ref, watch } from 'vue'

// A section with its own side list. From `md` up the list sits beside the
// content. Below it there is only room for one of the two: the page shows,
// and a back button swaps it for the list.
defineProps<{
    backLabel: string
    asideClass?: string
}>()

const page = usePage()
const listOpen = ref(false)

watch(() => page.url, () => {
    listOpen.value = false
})

// Picking the entry already open changes no URL, so the click closes the list.
function closeOnLink (event: MouseEvent): void {
    if ((event.target as HTMLElement).closest('a')) {
        listOpen.value = false
    }
}
</script>

<template>
    <div class="flex h-full flex-1">
        <aside
            class="w-full shrink-0 flex-col overflow-y-auto border-default md:flex md:border-e"
            :class="[listOpen ? 'flex' : 'hidden', asideClass ?? 'md:w-64']"
            @click="closeOnLink"
        >
            <slot name="aside" />
        </aside>

        <div
            class="min-w-0 flex-1 space-y-4 overflow-y-auto p-4 md:block"
            :class="listOpen ? 'hidden' : 'block'"
        >
            <UButton
                class="-ms-2 md:hidden"
                icon="i-lucide-chevron-left"
                color="neutral"
                variant="ghost"
                :label="backLabel"
                @click="listOpen = true"
            />

            <slot />
        </div>
    </div>
</template>
