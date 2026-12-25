<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { MoreHorizontal } from "@lucide/vue"
import { cn } from "cn"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <span
    aria-hidden="true"
    data-slot="pagination-ellipsis"
    :class="cn('flex size-9 items-center justify-center text-muted-foreground [&_svg:not([class*=\'size-\'])]:size-4', props.class)"
  >
    <MoreHorizontal />
    <span class="sr-only">More pages</span>
  </span>
</template>
