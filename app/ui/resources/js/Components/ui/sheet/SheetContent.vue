<script setup lang="ts">
import type { DialogContentEmits, DialogContentProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { X } from "@lucide/vue"
import { reactiveOmit } from "@vueuse/core"
import { cn } from "cn"
import { DialogClose, DialogContent, DialogPortal, useForwardPropsEmits } from "reka-ui"
import { buttonVariants } from "@/components/ui/button"
import SheetOverlay from "./SheetOverlay.vue"

defineOptions({
  inheritAttrs: false,
})

const props = withDefaults(
  defineProps<DialogContentProps & {
    side?: "top" | "right" | "bottom" | "left"
    showCloseButton?: boolean
    class?: HTMLAttributes["class"]
  }>(),
  {
    side: "right",
    showCloseButton: true,
  },
)
const emits = defineEmits<DialogContentEmits>()

const delegatedProps = reactiveOmit(props, "class", "side", "showCloseButton")
const forwarded = useForwardPropsEmits(delegatedProps, emits)
</script>

<template>
  <DialogPortal>
    <SheetOverlay />
    <DialogContent
      data-slot="sheet-content"
      :data-side="props.side"
      v-bind="{ ...$attrs, ...forwarded }"
      :class="
        cn(
          'fixed flex flex-col gap-4 bg-popover bg-clip-padding text-sm text-popover-foreground shadow-modal transition-[translate,opacity] duration-240 ease-out starting:opacity-0 data-[state=closed]:duration-200 motion-reduce:transition-[opacity] motion-reduce:duration-200 motion-reduce:data-[state=closed]:opacity-0 data-[side=bottom]:inset-x-0 data-[side=bottom]:bottom-0 data-[side=bottom]:h-auto motion-safe:data-[side=bottom]:starting:translate-y-full motion-safe:data-[side=bottom]:data-[state=closed]:translate-y-full data-[side=left]:inset-y-0 data-[side=left]:left-0 data-[side=left]:h-full data-[side=left]:w-3/4 data-[side=left]:sm:max-w-sm motion-safe:data-[side=left]:starting:-translate-x-full motion-safe:data-[side=left]:data-[state=closed]:-translate-x-full data-[side=right]:inset-y-0 data-[side=right]:right-0 data-[side=right]:h-full data-[side=right]:w-3/4 data-[side=right]:sm:max-w-sm motion-safe:data-[side=right]:starting:translate-x-full motion-safe:data-[side=right]:data-[state=closed]:translate-x-full data-[side=top]:inset-x-0 data-[side=top]:top-0 data-[side=top]:h-auto motion-safe:data-[side=top]:starting:-translate-y-full motion-safe:data-[side=top]:data-[state=closed]:-translate-y-full',
          props.class,
        )
      "
    >
      <slot />
      <DialogClose
        v-if="props.showCloseButton"
        :class="cn(buttonVariants({ variant: 'ghost', size: 'icon-sm' }), 'absolute top-4 right-4')"
      >
        <X />
        <span class="sr-only">Close</span>
      </DialogClose>
    </DialogContent>
  </DialogPortal>
</template>
