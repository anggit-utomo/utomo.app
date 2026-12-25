<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "cn"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <tfoot
    data-slot="table-footer"
    :class="cn('border-t-[0.5px] bg-muted font-medium text-foreground [&>tr]:last:border-b-0', props.class)"
  >
    <slot />
  </tfoot>
</template>
