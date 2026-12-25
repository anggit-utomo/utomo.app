<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "cn"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <div data-slot="table-container" class="relative w-full overflow-hidden overflow-x-auto rounded-lg border-[0.5px] border-border bg-card shadow-table">
    <table data-slot="table" :class="cn('w-full caption-bottom text-sm tabular-nums', props.class)">
      <slot />
    </table>
  </div>
</template>
