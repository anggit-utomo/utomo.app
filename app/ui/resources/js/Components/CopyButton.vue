<script setup lang="ts">
import { Check, Copy } from 'lucide-vue-next'
import { ref } from 'vue'
import { Button } from '@/components/ui/button'

const props = withDefaults(
  defineProps<{
    value: string
    label?: string
    size?: 'sm' | 'default' | 'icon'
  }>(),
  {
    label: 'Copy to clipboard',
    size: 'icon',
  },
)

const copied = ref(false)
let timer: ReturnType<typeof setTimeout> | null = null

const copy = async (): Promise<void> => {
  try {
    await navigator.clipboard.writeText(props.value)
    copied.value = true
    if (timer) clearTimeout(timer)
    timer = setTimeout(() => {
      copied.value = false
    }, 2000)
  } catch {
    copied.value = false
  }
}
</script>

<template>
  <Button
    type="button"
    variant="ghost"
    :size="size"
    :aria-label="copied ? 'Copied' : label"
    class="shrink-0"
    @click="copy"
  >
    <Check v-if="copied" class="size-3.5 text-emerald-700" />
    <Copy v-else class="size-3.5 text-muted-foreground" />
  </Button>
</template>
