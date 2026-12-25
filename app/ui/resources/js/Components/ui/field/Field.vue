<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import type { FieldVariants } from "."
import { cn } from "cn"
import { fieldVariants } from "."

const props = withDefaults(defineProps<{
  orientation?: FieldVariants["orientation"]
  class?: HTMLAttributes["class"]
}>(), {
  orientation: "vertical",
})
</script>

<template>
  <div
    role="group"
    data-slot="field"
    :data-orientation="props.orientation"
    :class="cn(fieldVariants({ orientation: props.orientation }), props.class)"
  >
    <slot />
  </div>
</template>
