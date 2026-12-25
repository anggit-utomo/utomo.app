<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "cn"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <tr
    data-slot="table-row"
    :class="cn('border-b-[0.5px] transition-colors duration-150 ease-out hover:bg-accent has-aria-expanded:bg-accent data-[state=selected]:bg-foreground/10', props.class)"
  >
    <slot />
  </tr>
</template>
