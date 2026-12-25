<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "cn"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <div
    data-slot="alert-description"
    :class="cn('text-sm text-pretty text-muted-foreground [&_a]:link-underline [&_a]:hover:text-foreground [&_p:not(:last-child)]:mb-4', props.class)"
  >
    <slot />
  </div>
</template>
