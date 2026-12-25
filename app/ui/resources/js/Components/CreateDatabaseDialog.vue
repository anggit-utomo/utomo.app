<script setup lang="ts">
import { ref, watch } from 'vue'
import { DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui'
import { queueDatabaseCreation, type ReadyCredentialPayload } from '@/lib/provisioningStore'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

export type { ReadyCredentialPayload }

const props = defineProps<{
  open: boolean
}>()

const emit = defineEmits<{
  'update:open': [value: boolean]
  created: [payload: { logicalName: string }]
}>()

const logicalName = ref('')
const validationError = ref<string | null>(null)

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      validationError.value = null
    }
  },
)

const submit = (): void => {
  const trimmed = logicalName.value.trim()
  if (!trimmed) return

  if (!/^[a-z][a-z0-9-]{2,47}$/.test(trimmed)) {
    validationError.value = 'Use 3–48 lowercase letters, numbers, or hyphens starting with a letter.'
    return
  }

  logicalName.value = ''
  validationError.value = null
  emit('update:open', false)
  queueDatabaseCreation(trimmed)
  emit('created', { logicalName: trimmed })
}
</script>

<template>
  <DialogRoot :open="open" @update:open="emit('update:open', $event)">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-40 bg-black/30 backdrop-blur-[2px]" />
      <DialogContent
        class="fixed top-1/2 left-1/2 z-50 w-[calc(100vw-2rem)] max-w-[440px] -translate-x-1/2 -translate-y-1/2 rounded-lg bg-card p-5 shadow-modal"
      >
        <div class="flex flex-col gap-1">
          <DialogTitle class="text-base text-foreground">Create database</DialogTitle>
          <DialogDescription class="text-sm text-muted-foreground">
            Give your PostgreSQL 16 database a short name. You'll have 3 seconds to cancel before creation starts.
          </DialogDescription>
        </div>

        <form class="mt-5 flex flex-col gap-4" @submit.prevent="submit">
          <div class="flex flex-col gap-1.5">
            <Label for="create-db-logical-name">Database name</Label>
            <Input
              id="create-db-logical-name"
              v-model="logicalName"
              type="text"
              required
              autofocus
              autocomplete="off"
              :aria-invalid="Boolean(validationError)"
              class="font-mono"
              placeholder="app-staging"
            />
            <p v-if="validationError" class="text-xs text-destructive">{{ validationError }}</p>
            <p v-else class="text-xs text-muted-foreground">Lowercase letters, numbers, or hyphens (3–48 chars).</p>
          </div>

          <div class="mt-2 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <Button type="button" variant="outline" @click="emit('update:open', false)">
              Cancel
            </Button>
            <Button type="submit" :disabled="!logicalName.trim()">
              Create database
            </Button>
          </div>
        </form>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>
