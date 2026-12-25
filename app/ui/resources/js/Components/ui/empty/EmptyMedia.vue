<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import type { EmptyMediaVariants } from "."
import { cn } from "cn"
import { emptyMediaVariants } from "."

const props = withDefaults(defineProps<{
  variant?: EmptyMediaVariants["variant"]
  class?: HTMLAttributes["class"]
}>(), {
  variant: "default",
})
</script>

<template>
  <div
    data-slot="empty-icon"
    :data-variant="props.variant"
    :class="cn(emptyMediaVariants({ variant: props.variant }), props.class)"
  >
    <slot />
  </div>
</template>
