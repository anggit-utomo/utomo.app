<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import type { ButtonVariants } from "@/components/ui/button"
import { cn } from "cn"
import { buttonVariants } from "@/components/ui/button"

const props = withDefaults(defineProps<{
  isActive?: boolean
  size?: ButtonVariants["size"]
  href?: string
  class?: HTMLAttributes["class"]
}>(), {
  size: "icon",
  isActive: false,
})
</script>

<template>
  <a
    data-slot="pagination-link"
    :data-active="props.isActive || undefined"
    :aria-current="props.isActive ? 'page' : undefined"
    :href="props.href"
    :class="
      cn(
        buttonVariants({ variant: 'ghost', size: props.size }),
        'tabular-nums',
        props.isActive && 'bg-secondary shadow-button hover:bg-[color-mix(in_oklab,var(--secondary)_96%,var(--foreground))]',
        props.class,
      )
    "
  >
    <slot />
  </a>
</template>
