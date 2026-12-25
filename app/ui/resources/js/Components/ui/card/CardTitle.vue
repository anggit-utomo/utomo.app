<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "cn"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <h3
    data-slot="card-title"
    :class="cn('font-heading text-base leading-6 font-medium text-balance group-data-[size=sm]/card:text-sm', props.class)"
  >
    <slot />
  </h3>
</template>
