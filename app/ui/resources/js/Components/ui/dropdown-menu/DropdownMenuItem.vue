<script setup lang="ts">
import type { DropdownMenuItemProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { reactiveOmit } from "@vueuse/core"
import { cn } from "cn"
import { DropdownMenuItem, useForwardProps } from "reka-ui"

const props = withDefaults(
  defineProps<DropdownMenuItemProps & {
    inset?: boolean
    variant?: "default" | "destructive"
    class?: HTMLAttributes["class"]
  }>(),
  {
    variant: "default",
  },
)
const delegatedProps = reactiveOmit(props, "class", "inset", "variant")
const forwardedProps = useForwardProps(delegatedProps)
</script>

<template>
  <DropdownMenuItem
    data-slot="dropdown-menu-item"
    :data-inset="props.inset || undefined"
    :data-variant="props.variant"
    v-bind="forwardedProps"
    :class="
      cn(
        'group/dropdown-menu-item relative flex min-h-9 shrink-0 cursor-default items-center gap-2 rounded-sm px-2 py-2 text-sm outline-hidden transition-colors duration-150 ease-out select-none focus:bg-accent focus:text-accent-foreground data-[inset]:pl-8 data-[variant=destructive]:text-destructive data-[variant=destructive]:focus:bg-destructive/10 data-[variant=destructive]:focus:text-destructive data-[disabled]:pointer-events-none data-[disabled]:opacity-60 [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*=\'size-\'])]:size-4 [&_svg:not([class*=\'text-\'])]:text-muted-foreground data-[variant=destructive]:*:[svg]:text-destructive',
        props.class,
      )
    "
  >
    <slot />
  </DropdownMenuItem>
</template>
