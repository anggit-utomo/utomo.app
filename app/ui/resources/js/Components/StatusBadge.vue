<script setup lang="ts">
import { computed } from 'vue'
import { cn } from '@/lib/utils'

const props = defineProps<{
  badge: {
    key: string
    label: string
    tone: 'neutral' | 'positive' | 'warning' | 'destructive'
    description?: string
  }
}>()

const toneClasses = computed(() => {
  switch (props.badge.tone) {
    case 'positive':
      return 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950 dark:text-emerald-300 dark:border-emerald-900'
    case 'warning':
      return 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-950 dark:text-amber-300 dark:border-amber-900'
    case 'destructive':
      return 'bg-red-50 text-red-700 border-red-200 dark:bg-red-950 dark:text-red-300 dark:border-red-900'
    default:
      return 'bg-muted text-muted-foreground border-border'
  }
})
</script>

<template>
  <span
    :title="badge.description"
    :class="
      cn(
        'inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] leading-4 tracking-[0.02em] whitespace-nowrap',
        toneClasses,
      )
    "
  >
    {{ badge.label }}
  </span>
</template>
