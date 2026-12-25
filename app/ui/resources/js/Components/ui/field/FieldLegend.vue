<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "cn"

const props = withDefaults(defineProps<{
  variant?: "legend" | "label"
  class?: HTMLAttributes["class"]
}>(), {
  variant: "legend",
})
</script>

<template>
  <legend
    data-slot="field-legend"
    :data-variant="props.variant"
    :class="cn('mb-3 font-medium data-[variant=label]:text-sm data-[variant=legend]:text-base', props.class)"
  >
    <slot />
  </legend>
</template>
