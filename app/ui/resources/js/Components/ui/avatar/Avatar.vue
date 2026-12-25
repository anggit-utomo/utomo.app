<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "cn"
import { AvatarRoot } from "reka-ui"

const props = withDefaults(defineProps<{
  size?: "default" | "sm" | "lg"
  class?: HTMLAttributes["class"]
}>(), {
  size: "default",
})
</script>

<template>
  <AvatarRoot
    data-slot="avatar"
    :data-size="props.size"
    :class="
      cn(
        'group/avatar relative flex size-8 shrink-0 rounded-full select-none after:absolute after:inset-0 after:rounded-full after:border-[0.5px] after:border-border after:mix-blend-darken data-[size=lg]:size-10 data-[size=sm]:size-6 dark:after:mix-blend-lighten',
        props.class,
      )
    "
  >
    <slot />
  </AvatarRoot>
</template>
