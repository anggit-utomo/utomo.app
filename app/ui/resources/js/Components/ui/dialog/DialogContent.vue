<script setup lang="ts">
import type { DialogContentEmits, DialogContentProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { X } from "@lucide/vue"
import { reactiveOmit } from "@vueuse/core"
import { cn } from "cn"
import { DialogClose, DialogContent, DialogPortal, useForwardPropsEmits } from "reka-ui"
import { buttonVariants } from "@/components/ui/button"
import DialogOverlay from "./DialogOverlay.vue"

defineOptions({
  inheritAttrs: false,
})

const props = withDefaults(
  defineProps<DialogContentProps & {
    showCloseButton?: boolean
    class?: HTMLAttributes["class"]
  }>(),
  {
    showCloseButton: true,
  },
)
const emits = defineEmits<DialogContentEmits>()

const delegatedProps = reactiveOmit(props, "class", "showCloseButton")
const forwarded = useForwardPropsEmits(delegatedProps, emits)
</script>

<template>
  <DialogPortal>
    <DialogOverlay />
    <DialogContent
      data-slot="dialog-content"
      v-bind="{ ...$attrs, ...forwarded }"
      :class="
        cn(
          'fixed top-1/2 left-1/2 grid w-full max-w-[calc(100%-2rem)] -translate-x-1/2 -translate-y-1/2 gap-4 rounded-lg bg-popover p-5 text-sm text-popover-foreground shadow-modal transition-[opacity,transform,filter] duration-240 ease-out outline-none sm:max-w-md data-[state=closed]:opacity-0 data-[state=closed]:translate-y-[calc(-50%+16px)] data-[state=closed]:blur-[4px] data-[state=closed]:duration-200 motion-reduce:transition-[opacity] motion-reduce:duration-200 motion-reduce:data-[state=closed]:translate-y-[-50%] motion-reduce:data-[state=closed]:blur-none',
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
