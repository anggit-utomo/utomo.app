<script setup lang="ts">
import { Badge } from '@/components/ui/badge'

interface BadgeMeta {
  key: string
  label: string
  tone: 'neutral' | 'positive' | 'warning'
  description: string
}

const props = defineProps<{
  badge: BadgeMeta
}>()

const toneClass = (tone: BadgeMeta['tone']): string => {
  if (tone === 'positive') {
    return 'bg-green-50 text-green-700 dark:bg-green-950 dark:text-green-300'
  }
  if (tone === 'warning') {
    return 'bg-warning-bg text-warning-fg'
  }
  return 'bg-muted text-muted-foreground'
}
</script>

<template>
  <Badge
    role="status"
    variant="outline"
    :title="props.badge.description"
    :data-status-key="props.badge.key"
    :class="toneClass(props.badge.tone)"
  >
    {{ props.badge.label }}
  </Badge>
</template>
