<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "cn"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <div
    data-slot="field-label"
    :class="cn('flex w-fit items-center gap-2 text-sm font-medium group-data-[disabled=true]/field:opacity-60', props.class)"
  >
    <slot />
  </div>
</template>
