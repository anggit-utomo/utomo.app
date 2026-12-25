<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { ChevronRight } from "@lucide/vue"
import { cn } from "cn"
import PaginationLink from "./PaginationLink.vue"

const props = withDefaults(defineProps<{
  text?: string
  href?: string
  class?: HTMLAttributes["class"]
}>(), {
  text: "Next",
})
</script>

<template>
  <PaginationLink
    aria-label="Go to next page"
    size="default"
    :href="props.href"
    :class="cn('pr-2!', props.class)"
  >
    <span class="hidden sm:block">{{ props.text }}</span>
    <ChevronRight data-icon="inline-end" />
  </PaginationLink>
</template>
