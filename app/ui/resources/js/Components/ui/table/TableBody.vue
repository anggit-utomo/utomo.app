<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "cn"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <tbody
    data-slot="table-body"
    :class="cn('text-muted-foreground [&_td:first-child]:text-foreground [&_tr:last-child]:border-0', props.class)"
  >
    <slot />
  </tbody>
</template>
