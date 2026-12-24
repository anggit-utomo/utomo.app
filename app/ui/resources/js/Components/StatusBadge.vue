<script setup lang="ts">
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
    return 'bg-[#ECFDF5] text-[#065F46] border-[#A7F3D0]'
  }
  if (tone === 'warning') {
    return 'bg-[#FFFBEB] text-[#92400E] border-[#FDE68A]'
  }
  return 'bg-[#F4F4F5] text-[#3F3F46] border-[#E4E4E7]'
}
</script>

<template>
  <span
    role="status"
    :title="props.badge.description"
    :data-status-key="props.badge.key"
    class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs"
    :class="toneClass(props.badge.tone)"
  >
    {{ props.badge.label }}
  </span>
</template>
