<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { ChevronLeft } from "@lucide/vue"
import { cn } from "cn"
import PaginationLink from "./PaginationLink.vue"

const props = withDefaults(defineProps<{
  text?: string
  href?: string
  class?: HTMLAttributes["class"]
}>(), {
  text: "Previous",
})
</script>

<template>
  <PaginationLink
    aria-label="Go to previous page"
    size="default"
    :href="props.href"
    :class="cn('pl-2!', props.class)"
  >
    <ChevronLeft data-icon="inline-start" />
    <span class="hidden sm:block">{{ props.text }}</span>
  </PaginationLink>
</template>
